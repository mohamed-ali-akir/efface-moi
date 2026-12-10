#!/usr/bin/env python3
"""Note la grille de commercialisation (GRILLE.md) sur un commit.

Usage : python -I scripts/grille.py [--rapide | --complet] [--commit <sha>]

Le script note toujours un clone propre du commit (git worktree), jamais l'arbre de travail : dépendances
installées depuis les fichiers de verrouillage, .env généré depuis .env.example. Les fichiers non commités ne
comptent donc pas.

Mode rapide (par défaut) : socle (style, analyse statique, tests, build, audits de dépendances), puis preuves par
sous-clause tirées des rapports JUnit de Pest et de Vitest.
Mode complet : en plus, lit sur GitHub les étapes de CI du commit noté (workflow « CI », jobs exigés seulement).

Rattachement (règle 3 de GRILLE.md) : un test prouve la sous-clause X s'il porte exactement une étiquette « [X] »
dans son libellé, est dans un fichier accepté pour le critère, est vert, non sauté, avec au moins une assertion ;
un test Pest doit en plus appartenir au groupe X (->group('X')).

Écrit reports/grille.json (chemins relatifs, SHA noté). Renvoie 0 seulement si le socle est vert et, en mode
complet, si aucun job de CI du commit n'est rouge. Bibliothèque standard seule.
"""
from __future__ import annotations

import argparse
import collections
import hashlib
import json
import re
import shutil
import subprocess
import sys
import tempfile
import traceback
import xml.etree.ElementTree as ET
from pathlib import Path

DEPOT = Path(__file__).resolve().parent.parent
RAPPORT = DEPOT / 'reports' / 'grille.json'

# Empreinte de GRILLE.md jusqu'à « ## Historique des changements de la grille » (exclu) : règles, critères,
# actions T et plafonds. Une grille modifiée sans relecture arrête le script.
EMPREINTE_GRILLE = '9c8427cedf4c6084700ce1e92fe61de28226256536fafe5f89acfb077e0dd7d0'

# Fichiers de configuration des contrôles, figés : les affaiblir (niveau, exclusions, règles) ferait passer le socle
# sans que le code progresse. Toute modification exige une demande de l'utilisateur, datée dans GRILLE.md.
CONFIG_FIGEE = {
    'backend/phpstan.neon': '49e1da9083c011118758fd5d69228bf6a12853366bac966d00c32c46ccbe5f37',
    'backend/phpunit.xml': '0e435b1d6a5d9920ee7d21d14042854831d31f18b49506e2fe0ebfa8d3353cbc',
    'frontend/eslint.config.js': '052d0286300b220838b81dd600dbc1bbea78d9092560c17e8b48bbfa631587bd',
    'frontend/tsconfig.json': '770b4140bbb581e2dfd9ea9946ffc9c75a1d86ba7d2db5f77c83e37cbdf9d808',
    'frontend/tsconfig.app.json': '8e5d12ba330e7d86409edec74b95451e0db22ee09b9426c94b5bf817571eddb0',
    'frontend/tsconfig.node.json': 'd366cc0827139db39c61815f22491bbfda56c654354a42ad7795143d314e45e8',
}
# Fichiers qui ne doivent pas exister (ils remplaceraient ou affaibliraient la configuration figée).
INTERDITS = ['backend/pint.json', 'backend/phpstan.neon.dist', 'backend/phpstan-baseline.neon',
             'backend/phpunit.xml.dist', 'frontend/vitest.config.ts', 'frontend/vitest.config.js',
             'frontend/vitest.config.mts', 'frontend/vitest.workspace.ts', 'frontend/.eslintignore']

# Jobs exigés par la protection de main : seules leurs étapes comptent comme preuves de CI.
JOBS_EXIGES = {'Backend (Pest)', 'Backend (Pest sur MySQL)', 'Frontend (tsc, eslint, vitest, build)'}

# Seuils minimaux de E3.
SEUIL_COUV_BACK = 85
SEUIL_COUV_FRONT = 70
SEUIL_MUTATIONS = 80
CIBLES_MUTATIONS = ['LegalAdvisor', 'DeadlineCalculator', 'Policies', 'UrlGuard']

# Fichiers de test acceptés par critère (liste fermée). « * » ne traverse pas « / » ; « ** » traverse.
PEST = {
    'A1': ['tests/Feature/Team*Test.php', 'tests/Feature/Invitation*Test.php', 'tests/Feature/Role*Test.php'],
    'A2': ['tests/Feature/Beneficiar*Test.php', 'tests/Feature/Mandate*Test.php'],
    'A3': ['tests/Feature/Smtp*Test.php', 'tests/Feature/SendingTest.php', 'tests/Feature/SendQuota*Test.php',
           'tests/Unit/Smtp*Test.php'],
    'A4': ['tests/Feature/Organization*Test.php', 'tests/Feature/Directory*Test.php', 'tests/Unit/Organization*Test.php'],
    'A5': ['tests/Unit/LegalAdvisorTest.php', 'tests/Unit/LetterGeneratorTest.php', 'tests/Unit/RequestKindLetterTest.php',
           'tests/Feature/Letter*Test.php'],
    'A6': ['tests/Unit/DeadlineCalculatorTest.php', 'tests/Feature/Deadline*Test.php', 'tests/Feature/LifecycleTest.php'],
    'A7': ['tests/Feature/Dashboard*Test.php', 'tests/Feature/Admin*Test.php'],
    'B1': ['tests/Feature/QueueTest.php', 'tests/Unit/QueueConfigurationTest.php', 'tests/Unit/DeployConfigTest.php'],
    'B2': ['tests/Feature/GmailTest.php', 'tests/Feature/Smtp*Test.php', 'tests/Feature/SendingTest.php',
           'tests/Feature/Scanner*Test.php', 'tests/Unit/*Sender*Test.php'],
    'B3': ['tests/Feature/LifecycleTest.php', 'tests/Feature/Transition*Test.php', 'tests/Feature/Deadline*Test.php'],
    'B4': ['tests/Feature/LetterGolden*Test.php', 'tests/Unit/LetterGolden*Test.php'],
    'B5': ['tests/Feature/Retention*Test.php', 'tests/Feature/Prun*Test.php'],
    'C1': ['tests/Feature/RouteInventory*Test.php'],
    'C2': ['tests/Feature/AccessMatrix*Test.php', 'tests/Feature/*PolicyTest.php'],
    'C3': ['tests/Feature/SecurityLog*Test.php', 'tests/Feature/AuditLog*Test.php'],
    'C4': ['tests/Feature/Legal*Test.php', 'tests/Feature/StructureIdentity*Test.php'],
    'C5': ['tests/Feature/EncryptionAtRestTest.php', 'tests/Feature/KeyRotation*Test.php'],
    'C7': ['tests/Feature/Owasp*Test.php', 'tests/Unit/WebSafetyTest.php', 'tests/Unit/DeployConfigTest.php',
           'tests/Feature/PageFetcherTest.php', 'tests/Feature/AuthTest.php'],
    'D1': ['tests/Feature/Health*Test.php', 'tests/Feature/Monitoring*Test.php'],
    'D2': ['tests/Feature/Backup*Test.php'],
    'D4': ['tests/Feature/StructureInstall*Test.php', 'tests/Feature/ConfigValidation*Test.php'],
    'D6': ['tests/Feature/Performance*Test.php'],
}
VITEST = {
    'A7': ['src/pages/Admin*.test.tsx', 'src/pages/Dashboard*.test.tsx', 'src/features/admin/*.test.tsx',
           'src/a11y/*.test.tsx'],
    'C4': ['src/pages/Legal*.test.tsx', 'src/pages/Privacy*.test.tsx'],
}

# Sous-clauses qui ne se prouvent pas par un test étiqueté.
#   ('juge', ([motifs], minimum)) : préconditions vérifiées ici ; jamais prouvée par le script seul.
#   ('ci', None) : étape d'un job exigé nommée « [X] … », verte sur le commit noté (mode complet).
#   ('socle', [checks]) : checks du socle.
#   ('meta', [sous-clauses]) : prouvée si toutes les sous-clauses listées le sont.
#   ('readme', None) : aucun nombre de tests écrit dans README.md (E1.a).
SPECIALES = {
    'A5.e': ('juge', (['docs/juridique/lettres.md'], 1)),
    'B4.c': ('ci', None),
    'C4.d': ('juge', (['docs/legal/*.md'], 4)),
    'C6.a': ('socle', ['composer audit', 'npm audit']),
    'C6.b': ('ci', None),
    'C7.d': ('meta', ['C7.a', 'C7.b', 'C7.c']),
    'D2.c': ('ci', None),
    'D3.a': ('ci', None), 'D3.b': ('ci', None), 'D3.c': ('ci', None), 'D3.d': ('ci', None), 'D3.e': ('ci', None),
    'D5.a': ('ci', None), 'D5.b': ('ci', None),
    'E1.a': ('readme', None),
    'E1.b': ('juge', (['README.md'], 1)), 'E1.c': ('juge', (['README.md'], 1)), 'E1.d': ('juge', (['README.md'], 1)),
    'E2.a': ('juge', (['docs/pilote/*.md'], 5)),
    'E3.a': ('ci', None), 'E3.b': ('ci', None), 'E3.c': ('ci', None),
}

ATTENDU = {
    'A1': 5, 'A2': 6, 'A3': 6, 'A4': 6, 'A5': 5, 'A6': 3, 'A7': 3,
    'B1': 4, 'B2': 4, 'B3': 2, 'B4': 3, 'B5': 5,
    'C1': 3, 'C2': 2, 'C3': 4, 'C4': 4, 'C5': 3, 'C6': 2, 'C7': 4,
    'D1': 3, 'D2': 3, 'D3': 5, 'D4': 3, 'D5': 2, 'D6': 2,
    'E1': 4, 'E2': 1, 'E3': 3,
}

ETIQUETTE = re.compile(r'\[([A-E]\d\.[a-z])\]')


class Arret(Exception):
    """Erreur qui empêche de noter : la note vaut 0."""


def sha256(chemin: Path) -> str:
    """Empreinte en fins de ligne Unix : identique sous Windows (autocrlf) et dans la CI Linux."""
    return hashlib.sha256(chemin.read_bytes().replace(b'\r\n', b'\n')).hexdigest()


def empreinte_grille(texte: str) -> str:
    tete = texte.split('## Historique des changements de la grille', 1)[0]
    return hashlib.sha256(tete.replace('\r\n', '\n').encode('utf-8')).hexdigest()


def lire_grille(racine: Path) -> tuple[dict[str, dict], str]:
    texte = (racine / 'GRILLE.md').read_text(encoding='utf-8')
    if EMPREINTE_GRILLE != 'A_REMPLIR' and empreinte_grille(texte) != EMPREINTE_GRILLE:
        raise Arret('GRILLE.md a changé (au-dessus de l\'historique) : relecture et demande de l\'utilisateur requises.')
    criteres = {}
    for ligne in texte.splitlines():
        m = re.match(r'^\| ([A-E]\d) \| (.+?) \| (\d+) \| (.+?) \| (.+?) \|$', ligne)
        if not m:
            continue
        cid, nom, pts, exige, _ = m.groups()
        parties = [p.strip() for p in exige.split(' ; ')]
        criteres[cid] = {'nom': nom, 'points': int(pts),
                         'clauses': {f'{cid}.{chr(97 + i)}': p for i, p in enumerate(parties)}}
    if {c: len(v['clauses']) for c, v in criteres.items()} != ATTENDU:
        raise Arret('GRILLE.md ne correspond plus à scripts/grille.py (critères ou sous-clauses).')
    if sum(v['points'] for v in criteres.values()) != 100:
        raise Arret('Le total des points de GRILLE.md ne vaut pas 100.')
    return criteres, texte


def empreinte_figee(texte: str) -> str | None:
    m = re.search(r'Empreinte de `scripts/grille\.py` : `([0-9a-f]{64})`', texte)
    return m.group(1) if m else None


def executable(nom: str, herd: str) -> list[str]:
    chemin = shutil.which(nom)
    if chemin:
        return [chemin]
    candidat = Path.home() / '.config' / 'herd' / 'bin' / herd
    if candidat.exists():
        return [str(candidat)]
    raise Arret(f'{nom} introuvable.')


def lancer(nom: str, cmd: list[str], cwd: Path, obligatoire: bool = False) -> dict:
    print(f'… {nom}', flush=True)
    try:
        r = subprocess.run(cmd, cwd=cwd, capture_output=True, text=True, encoding='utf-8', errors='replace')
    except OSError as e:
        r = None
        sortie, code = str(e), -1
    else:
        sortie, code = (r.stdout + r.stderr).strip(), r.returncode
    ok = code == 0
    print(f'  {"vert" if ok else "ROUGE"} ({code})', flush=True)
    if obligatoire and not ok:
        raise Arret(f'{nom} a échoué :\n' + '\n'.join(sortie.splitlines()[-20:]))
    return {'nom': nom, 'ok': ok, 'code': code, 'sortie': '' if ok else '\n'.join(sortie.splitlines()[-15:])}


def motif_regex(motif: str) -> re.Pattern:
    morceaux = re.split(r'(\*\*/|\*)', motif)
    regex = ''.join('(?:.*/)?' if m == '**/' else '[^/]*' if m == '*' else re.escape(m) for m in morceaux)
    return re.compile(regex + r'\Z')


def correspond(fichier: str, motifs: list[str]) -> bool:
    fichier = fichier.replace('\\', '/')
    return any(motif_regex(m).match(fichier) for m in motifs)


def etiquette_unique(nom: str) -> str | None:
    trouvees = ETIQUETTE.findall(nom)
    return trouvees[0] if len(trouvees) == 1 else None


def cas_pest(junit: Path) -> list[dict]:
    cas = []
    for tc in ET.parse(junit).iter('testcase'):
        enfants = {e.tag for e in tc}
        assertions = int(tc.get('assertions', '0') or 0)
        cas.append({
            'fichier': tc.get('file', '').split('::', 1)[0].replace('\\', '/'),
            'nom': tc.get('name', ''),
            'assertions': assertions,
            'valide': not ({'failure', 'error', 'skipped'} & enfants) and assertions > 0,
        })
    return cas


def groupes_pest(liste: Path) -> dict[str, collections.Counter]:
    """Pour chaque groupe Pest : nombre de tests par fichier (classe Tests\\X\\YTest -> tests/X/YTest.php)."""
    ns = '{https://xml.phpunit.de/testSuite}'
    groupes = {}
    for g in ET.parse(liste).getroot().iter(f'{ns}group'):
        compte = collections.Counter()
        for t in g.findall(f'{ns}test'):
            classe = t.get('id', '').split('::', 1)[0]
            classe = re.sub(r'^P\\', '', classe)
            compte['tests/' + '/'.join(classe.split('\\')[1:]) + '.php'] += 1
        groupes[g.get('name')] = compte
    return groupes


def cas_vitest(junit: Path) -> list[dict]:
    cas = []
    for tc in ET.parse(junit).iter('testcase'):
        enfants = {e.tag for e in tc}
        cas.append({'fichier': tc.get('classname', '').replace('\\', '/'), 'nom': tc.get('name', ''),
                    'assertions': None, 'valide': not ({'failure', 'error', 'skipped'} & enfants)})
    return cas


def sans_commentaires_yaml(texte: str) -> str:
    return '\n'.join(re.sub(r'(^|\s)#.*$', '', ligne) for ligne in texte.splitlines())


def bloc_etape(ci: str, clause: str) -> str | None:
    """Texte (sans commentaires) de l'unique étape dont le nom commence par « [X] »."""
    lignes = sans_commentaires_yaml(ci).splitlines()
    debuts = [i for i, l in enumerate(lignes) if re.match(r'^\s*(- )?name:\s*["\']?' + re.escape(f'[{clause}]'), l)]
    if len(debuts) != 1:
        return None
    i = debuts[0]
    retrait = len(lignes[i]) - len(lignes[i].lstrip(' -'))
    fin = i + 1
    while fin < len(lignes):
        l = lignes[fin]
        if l.strip() and (len(l) - len(l.lstrip(' ')) < retrait or re.match(r'^\s*- ', l)
                          and len(l) - len(l.lstrip(' ')) <= retrait):
            break
        fin += 1
    return '\n'.join(lignes[max(0, i - 1):fin])


def controle_ci_statique(ci: str) -> list[str]:
    ecarts = []
    propre = sans_commentaires_yaml(ci)
    if 'continue-on-error' in propre:
        ecarts.append('continue-on-error interdit dans ci.yml')
    if re.search(r'^\s*if:', propre, re.M):
        ecarts.append('condition if: interdite dans ci.yml')
    return ecarts


def controle_seuil(clause: str, bloc: str) -> str | None:
    if clause == 'E3.a':
        m = re.search(r'--coverage\b.*?--min=(\d+)', bloc, re.S)
        if not m or int(m.group(1)) < SEUIL_COUV_BACK:
            return f'[E3.a] : pest --coverage --min≥{SEUIL_COUV_BACK} absent'
    if clause == 'E3.b':
        m = re.search(r'--coverage\.thresholds\.lines[= ](\d+)', bloc)
        if not m or int(m.group(1)) < SEUIL_COUV_FRONT or '--coverage.enabled' not in bloc:
            return f'[E3.b] : vitest --coverage.enabled --coverage.thresholds.lines≥{SEUIL_COUV_FRONT} absent'
    if clause == 'E3.c':
        m = re.search(r'--mutate\b.*?--min=(\d+)', bloc, re.S)
        if not m or int(m.group(1)) < SEUIL_MUTATIONS:
            return f'[E3.c] : pest --mutate --min≥{SEUIL_MUTATIONS} absent'
        manquantes = [c for c in CIBLES_MUTATIONS if c not in bloc]
        if manquantes:
            return f'[E3.c] : cibles de mutation absentes : {manquantes}'
    return None


def etapes_ci(sha: str) -> tuple[dict[str, bool], list[str]]:
    gh = executable('gh', 'gh')
    def appel(args):
        r = subprocess.run(gh + args, cwd=DEPOT, capture_output=True, text=True, encoding='utf-8')
        if r.returncode != 0:
            raise Arret(f'gh {" ".join(args[:2])} a échoué : {r.stderr.strip()[:300]}')
        return json.loads(r.stdout)
    runs = appel(['run', 'list', '--commit', sha, '--json', 'databaseId,status,conclusion,workflowName',
                  '--limit', '30'])
    etapes: dict[str, bool] = {}
    rouges: list[str] = []
    ci_vu = False
    for run in runs:
        if run['status'] != 'completed':
            rouges.append(f"{run['workflowName']} : pas terminé")
            continue
        if run['conclusion'] not in ('success', 'skipped', 'neutral'):
            rouges.append(f"{run['workflowName']} : {run['conclusion']}")
        if run['workflowName'] != 'CI':
            continue
        ci_vu = True
        for job in appel(['run', 'view', str(run['databaseId']), '--json', 'jobs'])['jobs']:
            if job['conclusion'] != 'success':
                rouges.append(f"CI / {job['name']} : {job['conclusion']}")
            if job['name'] not in JOBS_EXIGES:
                continue
            for etape in job.get('steps', []):
                etapes[etape['name']] = etapes.get(etape['name'], True) and etape['conclusion'] == 'success'
    if not ci_vu:
        rouges.append('aucun run du workflow CI pour ce commit')
    return etapes, rouges


def readme_sans_nombre_de_tests(racine: Path) -> bool:
    texte = (racine / 'README.md').read_text(encoding='utf-8')
    return re.search(r'\d[\d\s]*\s*(tests?|essais)\b|\b(tests?|pest|vitest)\s*[:=(]\s*\d', texte, re.I) is None


def preconditions_juge(racine: Path, motifs: list[str], minimum: int) -> tuple[bool, str]:
    fichiers = {p for m in motifs for p in racine.glob(m) if p.is_file() and p.stat().st_size > 200}
    if len(fichiers) < minimum:
        return False, f'{len(fichiers)} fichier(s) non vide(s) pour {motifs}, {minimum} exigé(s)'
    for f in fichiers:
        for lien in re.findall(r'\]\(([^)#\s]+)', f.read_text(encoding='utf-8')):
            if re.match(r'^[a-z]+:', lien):
                continue
            cible = racine / lien.lstrip('/') if lien.startswith('/') else f.parent / lien
            if not cible.exists():
                return False, f'lien cassé dans {f.relative_to(racine).as_posix()} : {lien}'
    return True, 'préconditions remplies, attend le juge'


def preparer(sha: str, tmp: Path, php: list[str], composer: list[str]) -> Path:
    arbre = tmp / 'arbre'
    lancer('git worktree', ['git', 'worktree', 'add', '--detach', str(arbre), sha], DEPOT, obligatoire=True)
    back, front = arbre / 'backend', arbre / 'frontend'
    lancer('composer install', composer + ['install', '--no-interaction', '--no-progress', '--no-scripts'], back,
           obligatoire=True)
    shutil.copyfile(back / '.env.example', back / '.env')
    lancer('key:generate', php + ['artisan', 'key:generate', '--no-interaction'], back, obligatoire=True)
    lancer('npm ci', [executable('npm.cmd', 'npm')[0] if shutil.which('npm.cmd') else executable('npm', 'npm')[0],
                      'ci', '--no-audit', '--no-fund'], front, obligatoire=True)
    return arbre


def noter(args, rapport: dict) -> int:
    sha = subprocess.run(['git', 'rev-parse', args.commit], cwd=DEPOT, capture_output=True, text=True,
                         check=True).stdout.strip()
    rapport['sha'] = sha
    php = executable('php', 'php84/php.exe')
    composer = executable('composer', 'composer.bat')
    tmp = Path(tempfile.mkdtemp(prefix='grille-'))
    arbre = None
    try:
        arbre = preparer(sha, tmp, php, composer)
        criteres, texte_grille = lire_grille(arbre)
        figee = empreinte_figee(texte_grille)
        propre = sha256(arbre / 'scripts' / 'grille.py')
        if figee and figee != propre:
            raise Arret('scripts/grille.py du commit ne correspond pas à l\'empreinte inscrite dans GRILLE.md.')
        if figee and sha256(Path(__file__)) != figee:
            raise Arret('Le script lancé n\'est pas le script figé.')
        rapport['script_fige'] = bool(figee)

        ecarts_config = [f for f, h in CONFIG_FIGEE.items() if h != 'A_REMPLIR' and sha256(arbre / f) != h]
        ecarts_config += [f for f in INTERDITS if (arbre / f).exists()]
        back, front = arbre / 'backend', arbre / 'frontend'
        bin_ = front / 'node_modules' / '.bin'
        nodebin = lambda n: [str(bin_ / (n + '.cmd'))] if (bin_ / (n + '.cmd')).exists() else [str(bin_ / n)]
        j_pest, l_pest, j_vitest = tmp / 'pest.xml', tmp / 'liste.xml', tmp / 'vitest.xml'
        socle = [
            {'nom': 'configuration figée', 'ok': not ecarts_config, 'sortie': ', '.join(ecarts_config)},
            lancer('Pint', php + ['vendor/bin/pint', '--test'], back),
            lancer('Larastan', php + ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G'], back),
            lancer('Pest', php + ['vendor/bin/pest', '--log-junit', str(j_pest)], back),
            lancer('Liste Pest', php + ['vendor/bin/pest', '--list-tests-xml', str(l_pest)], back),
            lancer('composer audit', composer + ['audit', '--locked'], back),
            lancer('Vitest', nodebin('vitest') + ['run', '--config', 'vite.config.ts', '--expect.requireAssertions',
                                                 '--reporter=default', '--reporter=junit',
                                                 f'--outputFile.junit={j_vitest}'], front),
            lancer('tsc', nodebin('tsc') + ['-b'], front),
            lancer('ESLint', nodebin('eslint') + ['.'], front),
            lancer('build', nodebin('vite') + ['build'], front),
            lancer('npm audit', [shutil.which('npm.cmd') or shutil.which('npm'), 'audit', '--audit-level=high'], front),
        ]
        socle_ok = all(c['ok'] for c in socle)
        noms_ok = {c['nom'] for c in socle if c['ok']}
        rapport['socle'] = socle

        pest = cas_pest(j_pest) if j_pest.exists() else []
        groupes = groupes_pest(l_pest) if l_pest.exists() else {}
        vitest = cas_vitest(j_vitest) if j_vitest.exists() else []
        fails = {f.relative_to(front).as_posix() for f in (front / 'src').rglob('*.test.ts*')
                 if re.search(r'\.fails\s*\(', f.read_text(encoding='utf-8'))}

        ci_texte = (arbre / '.github' / 'workflows' / 'ci.yml').read_text(encoding='utf-8')
        etapes: dict[str, bool] = {}
        rouges: list[str] = []
        ecarts_ci = controle_ci_statique(ci_texte)
        if args.complet:
            etapes, rouges = etapes_ci(sha)

        statut: dict[str, dict] = {}
        multi = sorted({f"{c['fichier']} :: {c['nom']}" for c in pest + vitest if len(ETIQUETTE.findall(c['nom'])) > 1})

        def preuve_test(cid: str, clause: str) -> dict:
            p_cas = [c for c in pest if etiquette_unique(c['nom']) == clause]
            attendu = collections.Counter(c['fichier'] for c in p_cas)
            if p_cas and groupes.get(clause, collections.Counter()) != attendu:
                return {'prouvee': False, 'motif': f'tests étiquetés [{clause}] et groupe {clause} différents'}
            p_ok = [c for c in p_cas if c['valide'] and correspond(c['fichier'], PEST.get(cid, []))]
            v_ok = [c for c in vitest if etiquette_unique(c['nom']) == clause and c['valide']
                    and correspond(c['fichier'], VITEST.get(cid, [])) and c['fichier'] not in fails]
            tests = [{'test': f"{c['fichier']} :: {c['nom']}", 'assertions': c['assertions']} for c in p_ok + v_ok]
            if tests:
                return {'prouvee': True, 'tests': tests}
            return {'prouvee': False, 'motif': f'aucun test vert étiqueté [{clause}] dans un fichier accepté'}

        for cid, crit in criteres.items():
            for clause in crit['clauses']:
                genre, param = SPECIALES.get(clause, ('test', None))
                if genre == 'test':
                    statut[clause] = preuve_test(cid, clause)
                elif genre == 'socle':
                    ok = all(n in noms_ok for n in param)
                    statut[clause] = {'prouvee': ok, 'motif': '' if ok else f'socle rouge : {param}'}
                elif genre == 'readme':
                    ok = readme_sans_nombre_de_tests(arbre)
                    statut[clause] = {'prouvee': ok, 'motif': '' if ok else 'nombre de tests écrit dans README.md'}
                elif genre == 'juge':
                    ok, motif = preconditions_juge(arbre, *param)
                    statut[clause] = {'prouvee': False, 'attend_juge': ok, 'motif': motif}
                elif genre == 'ci':
                    bloc = bloc_etape(ci_texte, clause)
                    motif = None
                    if not args.complet:
                        motif = 'étape de CI : mode complet seulement'
                    elif ecarts_ci:
                        motif = '; '.join(ecarts_ci)
                    elif bloc is None:
                        motif = f'aucune étape unique nommée « [{clause}] … » dans ci.yml'
                    else:
                        motif = controle_seuil(clause, bloc)
                        vues = [n for n in etapes if etiquette_unique(n) == clause and n.startswith(f'[{clause}]')]
                        if not motif and (len(vues) != 1 or not etapes[vues[0]]):
                            motif = f'étape [{clause}] absente ou rouge dans un job exigé du run'
                    statut[clause] = {'prouvee': motif is None, 'motif': motif or ''}
            for clause in crit['clauses']:
                genre, param = SPECIALES.get(clause, ('test', None))
                if genre == 'meta':
                    ok = all(statut[c]['prouvee'] for c in param)
                    statut[clause] = {'prouvee': ok, 'motif': '' if ok else f'exige {param}'}

        def points(crit, avec_juge: bool) -> float:
            clauses = list(crit['clauses'])
            n = sum(1 for c in clauses if statut[c]['prouvee'] or (avec_juge and statut[c].get('attend_juge')))
            return crit['points'] if n == len(clauses) else crit['points'] / 2 if n * 2 >= len(clauses) else 0

        resultat, total, total_juge = {}, 0.0, 0.0
        for cid, crit in criteres.items():
            p, pj = points(crit, False), points(crit, True)
            total += p
            total_juge += pj
            resultat[cid] = {
                'nom': crit['nom'], 'points_max': crit['points'], 'points_script': p, 'points_si_juge_valide': pj,
                'sous_clauses': {c: {'texte': crit['clauses'][c], **statut[c]} for c in crit['clauses']},
                'manquantes': [c for c in crit['clauses'] if not statut[c]['prouvee']],
                'attend_juge': [c for c in crit['clauses'] if statut[c].get('attend_juge')],
            }
        regression = not socle_ok or bool(rouges)
        rapport.update({
            'jobs_ci_rouges': rouges, 'ecarts_ci': ecarts_ci, 'tests_a_plusieurs_etiquettes': multi,
            'regression': regression,
            'note_script': 0 if regression else total,
            'note_si_juge_valide': 0 if regression else total_juge,
            'criteres': resultat,
        })
        for cid, r in resultat.items():
            print(f"{cid} {r['points_script']:>4g}/{r['points_max']:<2} (juge : {r['points_si_juge_valide']:g})  "
                  f"manquantes : {', '.join(r['manquantes']) or '-'}")
        print(f"\nSocle : {'vert' if socle_ok else 'ROUGE'}" + (f' ; CI rouge : {rouges}' if rouges else ''))
        print(f"Note script ({rapport['mode']}) : {rapport['note_script']:g}/100, "
              f"si le juge valide ses sous-clauses : {rapport['note_si_juge_valide']:g}, sur {sha[:7]}"
              + ('' if figee else ' — SCRIPT NON FIGÉ : pas de note officielle'))
        return 1 if regression else 0
    finally:
        if arbre is not None:
            subprocess.run(['git', 'worktree', 'remove', '--force', str(arbre)], cwd=DEPOT, capture_output=True)
        shutil.rmtree(tmp, ignore_errors=True)


def main() -> int:
    if hasattr(sys.stdout, 'reconfigure'):
        sys.stdout.reconfigure(encoding='utf-8')
    if not sys.flags.isolated:
        print('Lancer avec python -I (mode isolé : aucun module local ne remplace la bibliothèque standard).')
        return 2
    parser = argparse.ArgumentParser()
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--rapide', action='store_true')
    mode.add_argument('--complet', action='store_true')
    parser.add_argument('--commit', default='HEAD')
    args = parser.parse_args()

    RAPPORT.parent.mkdir(exist_ok=True)
    RAPPORT.unlink(missing_ok=True)
    rapport = {'mode': 'complet' if args.complet else 'rapide', 'note_script': 0, 'note_si_juge_valide': 0}
    try:
        code = noter(args, rapport)
    except Arret as e:
        rapport.update({'erreur': str(e), 'note_script': 0, 'note_si_juge_valide': 0})
        print(f'ARRÊT : {e}')
        code = 2
    except Exception:
        rapport.update({'erreur': traceback.format_exc()[-2000:], 'note_script': 0, 'note_si_juge_valide': 0})
        traceback.print_exc()
        code = 2
    RAPPORT.write_text(json.dumps(rapport, ensure_ascii=False, indent=2), encoding='utf-8')
    return code


if __name__ == '__main__':
    sys.exit(main())
