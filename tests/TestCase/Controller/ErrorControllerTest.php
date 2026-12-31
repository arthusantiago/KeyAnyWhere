<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Controller\ErrorController;
use Cake\Core\Configure;
use Cake\Event\Event;
use Cake\Http\ServerRequest;
use Cake\I18n\I18n;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Controller\ErrorController Test Case
 *
 * @uses \App\Controller\ErrorController
 */
class ErrorControllerTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * As páginas de erro usam o layout público `falha` (sem menu e sem dados da sessão).
     *
     * @return void
     */
    public function testInitializeUsaOLayoutFalha(): void
    {
        $controller = new ErrorController(new ServerRequest(['url' => '/']));
        $controller->initialize();

        $this->assertSame('falha', $controller->viewBuilder()->getLayout());
    }

    /**
     * Em produção (debug desligado), uma URL inexistente mostra a página de erro com o layout `falha`.
     * Antes, os templates de erro pediam um layout `error` que não existe em templates/layout.
     *
     * @return void
     */
    public function testUrlInexistenteEmProducaoRenderizaPaginaDeErro(): void
    {
        $debugOriginal = Configure::read('debug');
        Configure::write('debug', false);
        // Com debug desligado, o HttpsEnforcerMiddleware exige HTTPS.
        $this->configRequest(['environment' => ['HTTPS' => 'on']]);

        try {
            $this->get('https://localhost/pagina-que-nao-existe');
        } finally {
            Configure::write('debug', $debugOriginal);
        }

        $this->assertResponseCode(404);
        $this->assertResponseContains('Erro ao acessar a URL');
        $this->assertResponseContains('Voltar a página inicial');
        $this->assertResponseNotContains('dropdown-menu');
    }

    /**
     * Test beforeFilter method - should be a no-op (does not call AppController::beforeFilter,
     * so the IP-block check does not run for error pages).
     *
     * @return void
     */
    public function testBeforeFilter(): void
    {
        $controller = new ErrorController(
            new ServerRequest(['url' => '/']),
        );

        $event = new Event('Controller.beforeFilter', $controller);

        try {
            $result = $controller->beforeFilter($event);
            $this->assertNull($result);
        } catch (Exception $e) {
            $this->fail('beforeFilter should not throw exception');
        }
    }

    /**
     * Test beforeRender method sets the 'Error' template path.
     *
     * @return void
     */
    public function testBeforeRenderSetsTemplatePath(): void
    {
        $request = new ServerRequest(['url' => '/error/not-found']);

        $controller = new ErrorController($request);
        $controller->initialize();

        $event = new Event('Controller.beforeRender', $controller);
        $controller->beforeRender($event);

        $viewBuilder = $controller->viewBuilder();
        $this->assertEquals('Error', $viewBuilder->getTemplatePath());
    }

    /**
     * Test afterFilter method - should be a no-op.
     *
     * @return void
     */
    public function testAfterFilter(): void
    {
        $controller = new ErrorController(
            new ServerRequest(['url' => '/']),
        );

        $event = new Event('Controller.afterFilter', $controller);

        try {
            $result = $controller->afterFilter($event);
            $this->assertNull($result);
        } catch (Exception $e) {
            $this->fail('afterFilter should not throw exception');
        }
    }

    /**
     * Test controller extends AppController
     *
     * @return void
     */
    public function testControllerExtendsAppController(): void
    {
        $this->assertTrue(is_subclass_of(
            'App\Controller\ErrorController',
            'App\Controller\AppController',
        ));
    }

    /**
     * Caminho `/api/...` sem rota: o erro sai em JSON (`{"mensagem": ...}`), não na página HTML.
     *
     * @return void
     */
    public function testRotaDeApiInexistenteRespondeJson(): void
    {
        $debugOriginal = Configure::read('debug');
        Configure::write('debug', false);
        $this->configRequest(['environment' => ['HTTPS' => 'on']]);

        try {
            $this->get('https://localhost/api/v1/nao-existe');
        } finally {
            Configure::write('debug', $debugOriginal);
        }

        // 404 sem rota; uma instalação que autentica a API antes do roteamento responde 401.
        $this->assertContains($this->_response?->getStatusCode(), [401, 404]);
        $this->assertContentType('application/json');
        $corpo = json_decode($this->_getBodyAsString(), true);
        $this->assertIsArray($corpo);
        $this->assertArrayHasKey('mensagem', $corpo);
        $this->assertResponseNotContains('<html');
    }

    /**
     * Faz a requisição como em produção (debug desligado, HTTPS) no idioma informado.
     *
     * @param string $idioma
     * @param string $metodo
     * @param string $url
     * @return void
     */
    private function requisitarEmProducao(string $idioma, string $metodo, string $url): void
    {
        $debugOriginal = Configure::read('debug');
        $idiomaOriginal = I18n::getLocale();
        Configure::write('debug', false);
        I18n::setLocale($idioma);
        $this->configRequest(['environment' => ['HTTPS' => 'on']]);

        try {
            $metodo === 'post' ? $this->post($url, ['campo' => 'valor']) : $this->get($url);
        } finally {
            Configure::write('debug', $debugOriginal);
            I18n::setLocale($idiomaOriginal);
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function idiomasProvider(): array
    {
        return [
            'português' => ['pt_BR', 'Não encontrado', 'Tipo do cookie CSRF ausente ou incorreto.'],
            'espanhol' => ['es', 'No encontrado', 'Tipo de la cookie CSRF ausente o incorrecto.'],
        ];
    }

    /**
     * As mensagens do CakePHP (inglês no código dele) saem no idioma da instalação, no título e no corpo.
     *
     * @param string $idioma
     * @param string $naoEncontrado
     * @return void
     */
    #[DataProvider('idiomasProvider')]
    public function testUrlInexistenteNoIdiomaDaInstalacao(string $idioma, string $naoEncontrado): void
    {
        $this->requisitarEmProducao($idioma, 'get', 'https://localhost/pagina-que-nao-existe');

        $this->assertResponseCode(404);
        $this->assertResponseContains("<title>{$naoEncontrado}</title>");
        $this->assertResponseRegExp('#<p>\s*' . $naoEncontrado . ' <strong>#');
        $this->assertResponseNotContains('Not Found');
    }

    /**
     * @param string $idioma
     * @param string $naoEncontrado
     * @param string $csrf
     * @return void
     */
    #[DataProvider('idiomasProvider')]
    public function testCsrfRecusadoNoIdiomaDaInstalacao(string $idioma, string $naoEncontrado, string $csrf): void
    {
        $this->requisitarEmProducao($idioma, 'post', 'https://localhost/users/login');

        $this->assertResponseCode(403);
        $this->assertResponseContains($csrf);
        $this->assertResponseNotContains($naoEncontrado);
    }

    /**
     * @param string $idioma
     * @param string $naoEncontrado
     * @return void
     */
    #[DataProvider('idiomasProvider')]
    public function testErroDeApiNoIdiomaDaInstalacao(string $idioma, string $naoEncontrado): void
    {
        $this->requisitarEmProducao($idioma, 'get', 'https://localhost/api/v1/nao-existe');

        if ($this->_response?->getStatusCode() === 401) {
            $this->markTestSkipped('Esta instalação autentica a API antes do roteamento.');
        }
        $this->assertResponseCode(404);
        $this->assertSame(['mensagem' => $naoEncontrado], json_decode($this->_getBodyAsString(), true));
    }
}
