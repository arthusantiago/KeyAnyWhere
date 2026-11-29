<?php
/*
 * Local configuration file to provide any overrides to your app.php configuration.
 * Copy and save this file as app_local.php and make changes as required.
 * Note: It is not recommended to commit files with credentials such as app_local.php
 * into source code version control.
 */
return [
    /*
     * Debug Level:
     *
     * Production Mode:
     * false: No error messages, errors, or warnings shown.
     *
     * Development Mode:
     * true: Errors and warnings shown.
     */
    'debug' => filter_var(env('DEBUG', false), FILTER_VALIDATE_BOOLEAN),

    /*
     * Security and encryption configuration
     *
     * - salt - A random string used in security hashing methods.
     *   The salt value is also used as the encryption key.
     *   You should treat it as extremely sensitive data.
     */
    'Security' => [
        'salt' => env('SECURITY_SALT'),
    ],

    /*
     * Connection information used by the ORM to connect
     * to your application's datastores.
     *
     * See app.php for more configuration options.
     */
    'Datasources' => [
        'default' => [
            'host' => env('DB_DEFAULT_HOST'),
            /*
             * CakePHP will use the default DB port based on the driver selected
             * MySQL on MAMP uses port 8889, MAMP users will want to uncomment
             * the following line and set the port accordingly
             */
            //'port' => 'non_standard_port_number',

            'username' => env('DB_DEFAULT_USER'),
            'password' => env('DB_DEFAULT_PASSWORD'),
            'database' => env('DB_DEFAULT_NAME'),
            'flags' => [],
            /*
             * If not using the default 'public' schema with the PostgreSQL driver
             * set it here.
             */
            //'schema' => 'myapp',

            /*
             * You can use a DSN string to set the entire configuration
             */
            'url' => env('DATABASE_URL'),
        ],

        /*
         * The test connection is used during the test suite.
         */
        'test' => [
            'host' => env('DB_TEST_HOST'),
            'port' => env('DB_TEST_PORT'),
            'username' => env('DB_TEST_USER'),
            'password' => env('DB_TEST_PASSWORD'),
            'database' => env('DB_TEST_NAME'),
            'timezone' => env('DB_TEST_TIMEZONE'),
            //'schema' => 'myapp',
        ],
    ],

    /*
     * Email configuration.
     *
     * Host and credential configuration in case you are using SmtpTransport
     *
     * See app.php for more configuration options.
     */
    'EmailTransport' => [
        'default' => [
            'host' => env('EMAIL_TRANSPORT_DEFAULT_HOST'),
            'port' => 465,
            'username' => env('EMAIL_TRANSPORT_DEFAULT_USER'),
            'password' => env('EMAIL_TRANSPORT_DEFAULT_PASSWORD'),
            'client' => null,
            'tls' => false,
        ],
    ],

    'Session' => [
        /* Modificando o nome do cookie para permitir execução no Google Chrome, no localhost. */
        'cookie' => 'Secure-KAW',
    ],

    'DebugKit' => [],
];
