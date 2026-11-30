<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Application;
use App\Service\AutorizadorConfigInicialInterface;
use App\Service\AutorizadorConfigInicialToken;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\TestSuite\TestCase;

/**
 * A configuração inicial só abre com o token da instalação (achado de segurança: quem chegasse primeiro
 * numa instalação nova virava root).
 */
class AutorizadorConfigInicialTokenTest extends TestCase
{
    private const TOKEN = 'token-de-teste-da-configuracao-inicial-0123456789';

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('ConfigInicial.token', self::TOKEN);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::delete('ConfigInicial');
        putenv('CONFIG_INICIAL_TOKEN');
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $query
     * @param \Cake\Http\Session|null $session
     * @return \Cake\Http\ServerRequest
     */
    private function requisicao(array $query = [], ?Session $session = null): ServerRequest
    {
        return new ServerRequest([
            'url' => '/users/config-inicial',
            'query' => $query,
            'session' => $session ?? new Session(),
        ]);
    }

    /**
     * @return void
     */
    public function testEhOAutorizadorPadraoDoContainer(): void
    {
        $app = new Application(dirname(__DIR__, 3) . '/config');
        $app->bootstrap();

        $this->assertInstanceOf(
            AutorizadorConfigInicialToken::class,
            $app->getContainer()->get(AutorizadorConfigInicialInterface::class),
        );
    }

    /**
     * @return void
     */
    public function testRecusaSemTokenOuComTokenErrado(): void
    {
        $autorizador = new AutorizadorConfigInicialToken();

        $this->assertFalse($autorizador->autoriza($this->requisicao()));
        $this->assertFalse($autorizador->autoriza($this->requisicao(['token' => 'errado'])));
        $this->assertFalse($autorizador->autoriza($this->requisicao(['token' => self::TOKEN . 'x'])));
        $this->assertFalse($autorizador->autoriza($this->requisicao(['token' => [self::TOKEN]])));
    }

    /**
     * O token certo libera e fica na sessão (só o hash), liberando as próximas requisições sem ele.
     *
     * @return void
     */
    public function testTokenCertoLiberaEFicaNaSessao(): void
    {
        $autorizador = new AutorizadorConfigInicialToken();
        $session = new Session();

        $this->assertTrue($autorizador->autoriza($this->requisicao(['token' => self::TOKEN], $session)));
        $this->assertSame(hash('sha256', self::TOKEN), $session->read(AutorizadorConfigInicialToken::SESSAO));
        $this->assertTrue($autorizador->autoriza($this->requisicao([], $session)));
    }

    /**
     * Trocar o token da instalação invalida a sessão liberada com o antigo; um hash qualquer na sessão
     * também não libera.
     *
     * @return void
     */
    public function testSessaoComHashDeOutroTokenNaoLibera(): void
    {
        $autorizador = new AutorizadorConfigInicialToken();
        $session = new Session();
        $session->write(AutorizadorConfigInicialToken::SESSAO, hash('sha256', 'token-antigo-da-configuracao-inicial-0123456789'));

        $this->assertFalse($autorizador->autoriza($this->requisicao([], $session)));

        $session->write(AutorizadorConfigInicialToken::SESSAO, ['qualquer']);
        $this->assertFalse($autorizador->autoriza($this->requisicao([], $session)));
    }

    /**
     * Sem token configurado, vazio ou curto, tudo é recusado — inclusive um `?token=` igual a ele.
     *
     * @return void
     */
    public function testSemTokenAceitavelConfiguradoRecusaTudo(): void
    {
        $autorizador = new AutorizadorConfigInicialToken();

        foreach (['', '   ', str_repeat('a', AutorizadorConfigInicialToken::TAMANHO_MINIMO - 1)] as $token) {
            Configure::write('ConfigInicial.token', $token);
            $this->assertNull(AutorizadorConfigInicialToken::tokenConfigurado());
            $this->assertFalse($autorizador->autoriza($this->requisicao(['token' => $token])));
        }

        $minimo = str_repeat('a', AutorizadorConfigInicialToken::TAMANHO_MINIMO);
        Configure::write('ConfigInicial.token', $minimo);
        $this->assertSame($minimo, AutorizadorConfigInicialToken::tokenConfigurado());
    }

    /**
     * Sem `ConfigInicial.token`, vale a variável de ambiente CONFIG_INICIAL_TOKEN.
     *
     * @return void
     */
    public function testSemConfigureUsaAVariavelDeAmbiente(): void
    {
        Configure::delete('ConfigInicial');
        $daVariavel = 'token-da-variavel-de-ambiente-0123456789abcdef';
        $anterior = [$_SERVER['CONFIG_INICIAL_TOKEN'] ?? null, $_ENV['CONFIG_INICIAL_TOKEN'] ?? null];
        unset($_SERVER['CONFIG_INICIAL_TOKEN'], $_ENV['CONFIG_INICIAL_TOKEN']);
        putenv('CONFIG_INICIAL_TOKEN=' . $daVariavel);

        try {
            $this->assertSame($daVariavel, AutorizadorConfigInicialToken::tokenConfigurado());
            $this->assertTrue((new AutorizadorConfigInicialToken())->autoriza($this->requisicao(['token' => $daVariavel])));
        } finally {
            if ($anterior[0] !== null) {
                $_SERVER['CONFIG_INICIAL_TOKEN'] = $anterior[0];
            }
            if ($anterior[1] !== null) {
                $_ENV['CONFIG_INICIAL_TOKEN'] = $anterior[1];
            }
        }
    }
}
