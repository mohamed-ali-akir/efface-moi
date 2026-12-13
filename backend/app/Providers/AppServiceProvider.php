<?php

namespace App\Providers;

use App\Models\User;
use App\Notifications\JobFailedAlert;
use App\Notifications\ScannerSourceDown;
use App\Services\Demo\DemoScanSource;
use App\Services\Mail\FakeSender;
use App\Services\Mail\GmailSender;
use App\Services\Mail\MailSender;
use App\Services\Mail\SmtpSender;
use App\Services\Monitoring\AdminAlerter;
use App\Services\Monitoring\Heartbeat;
use App\Services\Scanner\Scanner;
use App\Services\Scanner\Sources\CompanyRegistrySource;
use App\Services\Scanner\Sources\WebSearchSource;
use App\Services\Search\FakeSearchProvider;
use App\Services\Search\NullSearchProvider;
use App\Services\Search\SearchProvider;
use App\Services\Search\SearxngSearchProvider;
use App\Services\SecurityLog;
use App\Services\Web\DnsHostResolver;
use App\Services\Web\HostResolver;
use App\Support\ConfigValidator;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Le code dépend de l'interface MailSender ; le conteneur fournit l'implémentation.
        // Singleton : dans un test, on récupère la même FakeSender pour vérifier ce qui a été "envoyé".
        // En démo, jamais d'envoi réel, quelle que soit la configuration.
        $this->app->singleton(MailSender::class, fn () => match (config('app.demo') ? 'fake' : config('services.mail_sender')) {
            'gmail' => new GmailSender,
            'smtp' => new SmtpSender,
            default => new FakeSender,
        });

        // Résolution DNS réelle ; les tests la remplacent par une table fixe (aucun accès réseau).
        $this->app->bind(HostResolver::class, DnsHostResolver::class);

        // Moteur de recherche du scanner, choisi par SEARCH_PROVIDER (aucun par défaut).
        $this->app->singleton(SearchProvider::class, fn () => match (config('scanner.search.provider')) {
            'searxng' => new SearxngSearchProvider(config('scanner.search.searxng_url')),
            'fake' => new FakeSearchProvider,
            default => new NullSearchProvider,
        });

        // Sources du scanner : ajouter une source = ajouter sa classe ici. En démo : données fictives uniquement.
        $this->app->when(Scanner::class)->needs('$sources')->give(fn ($app) => config('app.demo')
            ? [$app->make(DemoScanSource::class)]
            : [$app->make(CompanyRegistrySource::class), $app->make(WebSearchSource::class)]);
    }

    public function boot(): void
    {
        // Production : configuration incomplète (identité, APP_URL, SMTP, APP_KEY…) = l'instance ne sert pas.
        ConfigValidator::guardBoot($this->app->isProduction(), $this->app->runningInConsole());

        // Les API Resources renvoient l'objet directement, sans l'envelopper dans { "data": ... }.
        JsonResource::withoutWrapping();

        /*
         * Supervision. Chaque worker bat à chaque tour de boucle (écrit au plus toutes les 30 s), sous le nom
         * de ses files (« mail,default », « scans ») : /up vérifie chaque groupe de monitoring.workers.
         * Un job qui a épuisé ses essais alerte les admins (e-mail, webhook), une fois par heure et par job.
         */
        Queue::looping(fn (Looping $event) => Heartbeat::workerLoop($event->queue));
        Queue::failing(function (JobFailed $event) {
            $job = class_basename($event->job->resolveName());
            $queue = $event->job->getQueue();
            app(AdminAlerter::class)->alert(
                'job_failed',
                ['job' => $job, 'queue' => $queue, 'error' => class_basename($event->exception)],
                // Échec d'une alerte elle-même (SMTP en panne) : pas de nouvel e-mail, qui échouerait à son tour
                // et relancerait une alerte à chaque heure ; le webhook, s'il existe, prévient quand même.
                in_array($event->job->resolveName(), [JobFailedAlert::class, ScannerSourceDown::class], true)
                    ? null
                    : new JobFailedAlert($job, $queue, class_basename($event->exception)),
                dedupKey: $job,
            );
        });

        // Journal de sécurité : connexions réussies et échouées (adresse visée réduite à une empreinte).
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                app(SecurityLog::class)->record(SecurityLog::LOGIN, $event->user);
            }
        });
        Event::listen(Failed::class, function (Failed $event) {
            $email = $event->credentials['email'] ?? null;
            app(SecurityLog::class)->record(SecurityLog::LOGIN_FAILED, null, null, [
                'email_hash' => is_string($email) ? SecurityLog::fingerprint($email) : null,
            ]);
        });

        /*
         * Mode démo : aucune notification ni aucun e-mail de l'application ne part (alerte de délai, fin de
         * scan, effacement non constaté…), quel que soit MAIL_MAILER. Laravel annule l'envoi quand un écouteur
         * de NotificationSending ou de MessageSending renvoie false. La configuration est relue à chaque
         * envoi : hors démo, les écouteurs renvoient null et ne changent rien.
         */
        Event::listen(NotificationSending::class, fn (): ?bool => config('app.demo') ? false : null);
        Event::listen(MessageSending::class, fn (): ?bool => config('app.demo') ? false : null);

        /*
         * Application servie sous un chemin (démo sur akir.alwaysdata.net/efface-moi). Pendant une requête
         * web, Laravel le détecte seul ; mais en ligne de commande (planificateur, file d'attente), il ne
         * connaît que APP_URL et perdrait le chemin. On force donc APP_URL pour que tous les liens générés
         * (e-mails, redirections) le gardent. À la racine d'un domaine, rien ne change.
         */
        $appUrl = (string) config('app.url');
        if (trim((string) parse_url($appUrl, PHP_URL_PATH), '/') !== '') {
            URL::forceRootUrl(rtrim($appUrl, '/'));
            URL::forceScheme((string) parse_url($appUrl, PHP_URL_SCHEME));
        }

        /*
         * Règles d'un nouveau mot de passe (inscription et réinitialisation) : 10 caractères minimum,
         * et absent des fuites connues. uncompromised() interroge Have I Been Pwned par k-anonymat :
         * seuls les 5 premiers caractères de l'empreinte SHA-1 partent, jamais le mot de passe.
         * Si le service ne répond pas, la règle laisse passer (une panne ne bloque pas l'inscription).
         */
        Password::defaults(fn () => Password::min(10)->uncompromised());

        /*
         * Formulaires accessibles sans être connecté (inscription, connexion, mot de passe oublié) :
         * 6 essais par minute, comptés séparément pour CHAQUE formulaire et chaque adresse IP.
         * Avec "throttle:6,1", le compteur était commun aux trois routes : 6 échecs de connexion
         * bloquaient aussi le formulaire « mot de passe oublié ».
         */
        RateLimiter::for('guest-forms', function (Request $request) {
            // Gabarit de la route (/api/invitations/{token}) et non chemin : varier le jeton ne remet pas le compteur à zéro.
            $form = $request->route()?->uri() ?? $request->path();
            $limits = [Limit::perMinute(6)->by($form.'|'.$request->ip())];

            // Même limite par adresse e-mail visée : changer d'IP à chaque essai (réseau de machines,
            // proxys) ne permet plus de tester des mots de passe sans fin sur un même compte.
            // Revers assumé : quelqu'un qui connaît l'adresse peut, avec 6 essais par minute, bloquer la
            // connexion de ce compte tant qu'il continue (au plus 1 minute après son dernier essai). Le compte n'est
            // ni verrouillé ni modifié. Choix noté dans « Limites connues » du README.
            // Lu avant la validation : un tableau ({"email": ["x"]}) est ignoré ici, la validation le refusera (422).
            $input = $request->input('email');
            $email = is_string($input) ? mb_strtolower(trim($input)) : '';
            if ($email !== '') {
                $limits[] = Limit::perMinute(6)->by($form.'|email|'.$email);
            }

            return $limits;
        });

        // Routes de l'utilisateur connecté : de quoi naviguer normalement, pas de quoi aspirer l'API en boucle.
        RateLimiter::for('authenticated', fn (Request $request) => Limit::perMinute(120)->by('user|'.($request->user()->id ?? $request->ip())));

        // Bouton « Essayer la démo » : 10 entrées par minute et par adresse IP (chaque entrée crée une session).
        RateLimiter::for('demo-entry', fn (Request $request) => Limit::perMinute(10)->by('demo-entry|'.$request->ip()));

        // PDF de plainte et export JSON : chaque appel construit un fichier entier, d'où une limite plus basse.
        RateLimiter::for('downloads', fn (Request $request) => Limit::perMinute(10)->by('downloads|'.($request->user()->id ?? $request->ip())));
    }
}
