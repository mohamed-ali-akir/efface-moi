<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    // Les dates sont stockées en UTC ; elles sont affichées à l'utilisateur dans ce fuseau
    // (lettres, dossier PDF). Le front, lui, utilise le fuseau du navigateur.
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Europe/Paris'),

    /*
     * Mode démo (mise en ligne publique pour un CV) : aucun envoi réel (Gmail simulé, e-mails de
     * l'application bloqués), scanner sur données fictives, inscription, Gmail et réglages du compte
     * désactivés, compte de démo réinitialisé toutes les heures (demo:reset). Désactivé par défaut.
     * Le compte de démo n'a pas de mot de passe connu : on y entre par POST /api/demo.
     * filter_var et non (bool) : (bool) "no" ou (bool) "off" vaut true et activerait la démo par erreur.
     */
    'demo' => filter_var(env('APP_DEMO', false), FILTER_VALIDATE_BOOLEAN),
    'demo_email' => 'demo@example.test',

    /*
     * « particulier » : chacun crée son compte et gère ses propres demandes.
     * « structure » : instance d'une association ou d'un cabinet ; inscription publique fermée, les agents
     * sont invités par un admin (voir config/team.php et `php artisan team:admin`).
     */
    // Valeur brute : une faute de frappe (« struture ») ne doit pas ouvrir en silence l'inscription publique.
    // ConfigValidator la refuse au démarrage en production ; ailleurs, tout ce qui n'est pas « structure »
    // se comporte comme « particulier ».
    'mode' => (string) env('APP_MODE', 'particulier'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
