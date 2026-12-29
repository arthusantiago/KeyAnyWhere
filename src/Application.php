<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.3.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App;

use App\Console\MigrateSemDumpCommand;
use App\Middleware\CsrfProtectionKawMiddleware;
use App\Middleware\EmailLoginNormalizadoMiddleware;
use App\Middleware\SecurityHeadersKawMiddleware;
use App\Middleware\SessionsKawMiddleware;
use App\Service\AutorizadorConfigInicialInterface;
use App\Service\AutorizadorConfigInicialToken;
use App\Service\EnviadorRecuperacaoSenhaInterface;
use App\Service\EnviadorRecuperacaoSenhaSmtp;
use App\Service\RecuperacaoAdministradorLink;
use App\Service\RecuperacaoSenha;
use App\Service\VerificadorSenhaInseguraInterface;
use App\Service\VerificadorSenhaInseguraTabela;
use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\AuthenticationServiceProviderInterface;
use Authentication\Middleware\AuthenticationMiddleware;
use Cake\Console\CommandCollection;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\Middleware\HttpsEnforcerMiddleware;
use Cake\Http\Middleware\SecurityHeadersMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\Routing\Router;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Application setup class.
 *
 * This defines the bootstrapping logic and middleware layers you
 * want to use in your application.
 *
 * @extends \Cake\Http\BaseApplication<\App\Application>
 */
class Application extends BaseApplication implements AuthenticationServiceProviderInterface
{
    public const DESENVOLVIMENTO = 0;
    public const PRODUCAO = 1;
    public const SANDBOX = 2;
    public const TESTE = 3;

    /**
     * Analisa em qual ambiente (desenvolvimento/producao/teste e etc) a aplicação está executando.
     * O comportamento padrão é comparar o ambiente perguntado via parametro com o ambiente de execução corrente,
     * e responder se é igual ou não.
     * Se for informado $isEnvironment === false, será retornado o ambiente corrente.
     *
     * @access public static
     * @param bool $isEnvironment Default: self::PRODUCAO
     * @return int|bool
     */
    public static function isTheExecutionEnvironment(int|bool $isEnvironment = self::PRODUCAO): int|bool
    {
        // ambiente default
        $ambienteCorrente = self::PRODUCAO;

        if (
            Configure::read('debug') === true
            && (file_exists(CONFIG . '.env') || !getenv('SERVER_NAME'))
        ) {
            $ambienteCorrente = self::DESENVOLVIMENTO;
        }
        /* Adicionar aqui mais validações de ambiente */

        if ($isEnvironment === false) {
            return $ambienteCorrente;
        }

        return $ambienteCorrente === $isEnvironment;
    }

    /**
     * Verifica se a aplicação está sendo executada dentro da suite de testes (PHPUnit).
     *
     * @return bool True se estiver rodando dentro do PHPUnit, false caso contrário.
     */
    public function isRunningUnitTests(): bool
    {
        return defined('PHPUNIT_TESTSUITE') || defined('PHPUNIT_COMPOSER_INSTALL');
    }

    /**
     * Nome do cookie CSRF. O prefixo `__Secure-` exige HTTPS, que o servidor de desenvolvimento não tem.
     * Público para os testes de integração usarem o mesmo nome (ver tests/TestCase/Controller/CsrfTestTrait.php).
     *
     * @return string
     */
    public static function nomeCookieCsrf(): string
    {
        return self::isTheExecutionEnvironment(self::DESENVOLVIMENTO) ? 'Secure-csrfToken' : '__Secure-csrfToken';
    }

    /**
     * Se a requisição é de uma rota de API (`/api/...`).
     *
     * As rotas de API autenticam por token (cabeçalho), não pelo cookie de sessão: por isso não passam
     * pelo CSRF e não são redirecionadas para o login. O core ainda não tem API; a regra serve a qualquer
     * API registrada por um plugin (ver config/plugins_local.php).
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @return bool
     */
    public static function ehRotaApi(ServerRequestInterface $request): bool
    {
        $caminho = $request->getUri()->getPath();

        return $caminho === '/api' || str_starts_with($caminho, '/api/');
    }

    /**
     * Regra do `skipCheckCallback()` do CSRF. O middleware guarda um único callback: toda regra nova de
     * exceção ao CSRF entra aqui.
     *
     * Os testes não pulam a verificação: validam o CSRF como em produção (ver CsrfTestTrait).
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @return bool
     */
    public function pulaVerificacaoCsrf(ServerRequestInterface $request): bool
    {
        return self::ehRotaApi($request);
    }

    /**
     * Load all the application configuration and bootstrap logic.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        // Call parent to load bootstrap from files.
        parent::bootstrap();

        if (PHP_SAPI === 'cli') {
            $this->bootstrapCli();
        } else {
            FactoryLocator::add(
                'Table',
                (new TableLocator())->allowFallbackClass(false),
            );
        }

        /*
         * Only try to load DebugKit in development mode
         * Debug Kit should not be installed on a production system
         */
        if (self::isTheExecutionEnvironment(self::DESENVOLVIMENTO)) {
            $this->addPlugin('DebugKit');
            $this->addPlugin('IdeHelper');
        }

        // Load more plugins here
    }

    /**
     * Setup the middleware queue your application will use.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue to setup.
     * @return \Cake\Http\MiddlewareQueue The updated middleware queue.
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue
            // Catch any exceptions in the lower layers,
            // and make an error page/response
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))

            // Handle plugin/theme assets like CakePHP normally does.
            ->add(new AssetMiddleware([
                'cacheTime' => Configure::read('Asset.cacheTime'),
            ]))

            // Add routing middleware.
            // If you have a large number of routes connected, turning on routes
            // caching in production could improve performance.
            // See https://github.com/CakeDC/cakephp-cached-routing
            ->add(new RoutingMiddleware($this))

            // Parse various types of encoded request bodies so that they are
            // available as array through $request->getData()
            // https://book.cakephp.org/4/en/controllers/middleware.html#body-parser-middleware
            ->add(new BodyParserMiddleware())
            // E-mail do login sem espaços e em minúsculas, antes de o Authentication procurar o usuário.
            ->add(new EmailLoginNormalizadoMiddleware())
            // add Authentication after RoutingMiddleware
            ->add(new AuthenticationMiddleware($this));

            // Cross Site Request Forgery (CSRF) Protection Middleware
            // https://book.cakephp.org/4/en/controllers/middleware.html#cross-site-request-forgery-csrf-middleware
            $csrfProtecConfig = [
                'cookieName' => self::nomeCookieCsrf(),
                'httponly' => true,
                'secure' => true,
                'samesite' => 'Strict',
            ];
            // Renova, no GET, o cookie CSRF assinado com um SECURITY_SALT anterior (ver a classe).
            $csrf = new CsrfProtectionKawMiddleware($csrfProtecConfig);
            // Só as rotas de API (ver pulaVerificacaoCsrf()).
            $csrf->skipCheckCallback(function (ServerRequestInterface $request): bool {
                return $this->pulaVerificacaoCsrf($request);
            });
            $middlewareQueue->add($csrf);

        // Forçando HTTPS em todas as conexões;
        $middlewareQueue->add(new HttpsEnforcerMiddleware([
            'headers' => ['X-Https-Upgrade' => 1],
            'hsts' => [
                // 31536000 = 60 * 60 * 24 * 365
                'maxAge' => 31536000,
                'includeSubDomains' => true,
                'preload' => true,
            ],
        ]));

        $securityHeaders = new SecurityHeadersKawMiddleware();
        $securityHeaders
            ->setReferrerPolicy(SecurityHeadersMiddleware::STRICT_ORIGIN_WHEN_CROSS_ORIGIN)
            ->setXssProtection(SecurityHeadersMiddleware::XSS_DISABLED)
            ->setCrossDomainPolicy(SecurityHeadersMiddleware::NONE)
            ->noSniff()
            ->noOpen()
            ->noIndex();

        if (self::isTheExecutionEnvironment()) {
            $securityHeaders->setXFrameOptions(SecurityHeadersMiddleware::DENY);
            $securityHeaders->setContentSecurityPolicy((array)Configure::read('Kaw.Seguranca.csp', []));
        }

            $middlewareQueue->add($securityHeaders);
            $middlewareQueue->add(new SessionsKawMiddleware());

        return $middlewareQueue;
    }

    /**
     * Register application container services.
     *
     * @param \Cake\Core\ContainerInterface $container The Container to update.
     * @return void
     * @link https://book.cakephp.org/4/en/development/dependency-injection.html#dependency-injection
     */
    public function services(ContainerInterface $container): void
    {
        // Implementações padrão; o services() de um plugin pode trocá-las
        // ($container->extend(Interface::class)->setConcrete(...)).
        $container->add(VerificadorSenhaInseguraInterface::class, VerificadorSenhaInseguraTabela::class);
        $container->add(AutorizadorConfigInicialInterface::class, AutorizadorConfigInicialToken::class);
        $container->add(EnviadorRecuperacaoSenhaInterface::class, EnviadorRecuperacaoSenhaSmtp::class);
        $container->add(RecuperacaoSenha::class)->addArgument(EnviadorRecuperacaoSenhaInterface::class);
        $container->add(RecuperacaoAdministradorLink::class)->addArgument(RecuperacaoSenha::class);
    }

    /**
     * Bootstrapping for CLI application.
     *
     * That is when running commands.
     *
     * @return void
     */
    protected function bootstrapCli(): void
    {
        $this->addOptionalPlugin('Cake/Repl');
        // Em produção (composer install --no-dev) a classe do Bake não existe, mas o pacote pode continuar
        // listado no vendor/cakephp-plugins.php; carregá-lo assim gera um deprecated em todo bin/cake.
        if (class_exists('Bake\BakePlugin')) {
            $this->addPlugin('Bake');
        }

        $this->addPlugin('Migrations');

        // Load more plugins here
    }

    /**
     * Comandos dos plugins; fora do desenvolvimento, o `migrations migrate` não grava o dump do schema.
     *
     * O dump (`config/Migrations/schema-dump-*.lock`) só serve ao `bake migration_diff`, e em produção a
     * pasta do código é somente leitura para quem roda a CLI: o comando aplicava as migrations e terminava
     * com erro. Roda depois do `console()` da aplicação, por isso a troca é feita aqui.
     *
     * @param \Cake\Console\CommandCollection $commands Comandos registrados até aqui.
     * @return \Cake\Console\CommandCollection
     */
    public function pluginConsole(CommandCollection $commands): CommandCollection
    {
        $commands = parent::pluginConsole($commands);

        if (!self::isTheExecutionEnvironment(self::DESENVOLVIMENTO) && $commands->has('migrations migrate')) {
            $commands->add('migrations migrate', MigrateSemDumpCommand::class);
        }

        return $commands;
    }

    /**
     * Returns a authentication service instance.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return \Authentication\AuthenticationServiceInterface
     */
    public function getAuthenticationService(ServerRequestInterface $request): AuthenticationServiceInterface
    {
        // Sem redirecionamento para o login nos testes e nas rotas de API: a API responde com o próprio
        // erro (401/403), não com a tela de login da aplicação web.
        $config = [
            'queryParam' => 'redirect',
            'unauthenticatedRedirect' => $this->isRunningUnitTests() || self::ehRotaApi($request)
                ? null
                : Router::url('/users/login'),
        ];

        $authenticationService = new AuthenticationService($config);

        $fields = [
            'username' => 'email',
            'password' => 'password',
        ];

        // Load the authenticators, you want session first
        $authenticationService->loadAuthenticator('Authentication.Session');
        // Configure form data check to pick email and password. O identifier é passado direto ao
        // authenticator; no cakephp/authentication 4, a configuração dele exige `className`.
        $authenticationService->loadAuthenticator('Authentication.Form', [
            'identifier' => [
                'className' => 'Authentication.Password',
                'fields' => $fields,
            ],
            'fields' => $fields,
            'loginUrl' => Router::url('/users/login'),
        ]);

        return $authenticationService;
    }
}
