<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Application;
use App\Log\Seguranca;
use App\Model\Entity\User;
use App\Model\Table\UsersTable;
use App\Test\TestCase\Log\CapturaLogSegurancaTrait;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PragmaRX\Google2FA\Google2FA;

/**
 * O bloqueio do login por excesso de tentativas e o código do segundo fator de uso único.
 *
 * @uses \App\Controller\UsersController
 */
class LimiteLoginTest extends TestCase
{
    use IntegrationTestTrait;
    use CsrfTestTrait;
    use CapturaLogSegurancaTrait;
    use ConfiguracaoKawIsoladaTrait;

    private const EMAIL = 'pessoa.limite@example.com';

    private const MENSAGEM = 'Credenciais de acesso incorretas. Depois de várias tentativas, '
        . 'o login fica bloqueado por 15 minutos.';

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.Auditorias',
        'app.EventosSeguranca',
        'app.LoginTentativas',
    ];

    private string $senha;

    private string $segredo;

    private bool $debugOriginal;

    /**
     * Com o debug desligado, como numa instalação de verdade: o segundo fator é conferido.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->senha = 'Aa1!' . bin2hex(random_bytes(8));
        $this->segredo = (new Google2FA())->generateSecretKey();
        $this->criarUsuario(self::EMAIL);
        $this->enableSecurityToken();

        $this->debugOriginal = (bool)Configure::read('debug');
        Configure::write('debug', false);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::write('debug', $this->debugOriginal);
        DateTime::setTestNow(null);
        parent::tearDown();
    }

    /**
     * Depois de 10 senhas erradas, nem a certa entra; a resposta é sempre a mesma.
     *
     * @return void
     */
    public function testSenhasErradasBloqueiamAConta(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->entrar(senha: self::senhaErrada(), ip: '203.0.113.' . $i);
            $this->assertRecusado();
        }

        // De outro IP: o limite é da conta.
        $this->entrar(ip: '203.0.113.99');
        $this->assertRecusado();

        $linha = $this->logSeguranca(Seguranca::LOGIN_BLOQUEADO);
        $this->assertSame('warning', $linha['nivel']);
        $this->assertIsInt($linha['contexto']['conta_id']);
        $this->assertStringNotContainsString(self::EMAIL, (string)json_encode($this->logsSeguranca()));
    }

    /**
     * O e-mail sem conta bloqueia igual: senão o bloqueio diria quais contas existem.
     *
     * @return void
     */
    public function testEmailSemContaBloqueiaIgual(): void
    {
        for ($i = 1; $i <= 11; $i++) {
            $this->entrar(email: 'ninguem@example.com', ip: '203.0.113.' . $i);
            $this->assertRecusado();
        }

        $this->assertNull($this->logSeguranca(Seguranca::LOGIN_BLOQUEADO)['contexto']['conta_id']);
    }

    /**
     * Mudar a caixa ou pôr espaços no e-mail não abre uma contagem nova.
     *
     * @return void
     */
    public function testVariacoesDoEmailContamJuntas(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->entrar(email: $i % 2 ? ' ' . strtoupper(self::EMAIL) : self::EMAIL . ' ', senha: self::senhaErrada());
        }

        $this->entrar();
        $this->assertRecusado();
    }

    /**
     * @return void
     */
    public function testBloqueioTerminaEm15Minutos(): void
    {
        $inicio = new DateTime();
        DateTime::setTestNow($inicio);
        for ($i = 1; $i <= 10; $i++) {
            $this->entrar(senha: self::senhaErrada());
        }

        DateTime::setTestNow($inicio->addSeconds(899));
        $this->entrar();
        $this->assertRecusado();

        DateTime::setTestNow($inicio->addSeconds(900));
        $this->entrar();
        $this->assertEntrou();
    }

    /**
     * @return void
     */
    public function testLoginCertoZeraAContagem(): void
    {
        for ($i = 1; $i <= 9; $i++) {
            $this->entrar(senha: self::senhaErrada());
        }
        $this->entrar();
        $this->assertEntrou();

        $this->_session = [];
        $this->liberarCodigoUsado();
        for ($i = 1; $i <= 9; $i++) {
            $this->entrar(senha: self::senhaErrada());
        }
        $this->entrar();
        $this->assertEntrou();
    }

    /**
     * Quem tem uma conta não zera a contagem de outra: o POST com a sessão dele aberta já chega
     * autenticado, com qualquer e-mail no formulário.
     *
     * @return void
     */
    public function testSessaoDeOutraContaNaoZeraAContagem(): void
    {
        $atacante = $this->criarUsuario('atacante@example.com');
        for ($i = 1; $i <= 9; $i++) {
            $this->entrar(senha: self::senhaErrada());
        }

        $this->session(['Auth' => $atacante]);
        $this->entrar(senha: self::senhaErrada(), codigo: '');
        $this->_session = [];

        $this->entrar();
        $this->assertRecusado();
    }

    /**
     * Com a senha certa, 5 códigos errados bloqueiam, e nem o código certo entra.
     *
     * @return void
     */
    public function testCodigosErradosBloqueiamOUsuario(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->entrar(codigo: $this->codigoErrado(), ip: '203.0.113.' . $i);
            $this->assertRecusado();
        }

        $this->entrar(ip: '203.0.113.99');
        $this->assertRecusado();

        $linha = $this->logSeguranca(Seguranca::LOGIN_2FA_BLOQUEADO);
        $this->assertSame('error', $linha['nivel']);
        $this->assertIsInt($linha['contexto']['conta_id']);
    }

    /**
     * O que não tem o formato de um código não é um palpite.
     *
     * @return void
     */
    public function testCodigoForaDoFormatoNaoGastaTentativa(): void
    {
        foreach (['', '12345', '1234567', 'abcdef', ['123456'], null] as $codigo) {
            $this->entrar(codigo: $codigo);
            $this->assertRecusado();
        }

        $this->entrar();
        $this->assertEntrou();
    }

    /**
     * Os aplicativos mostram o código em dois grupos.
     *
     * @return void
     */
    public function testCodigoComEspacoEntra(): void
    {
        $this->entrar(codigo: substr($this->codigoCerto(), 0, 3) . ' ' . substr($this->codigoCerto(), 3));
        $this->assertEntrou();
    }

    /**
     * @return void
     */
    public function testCodigoValeUmaVez(): void
    {
        $codigo = $this->codigoCerto();
        $this->entrar(codigo: $codigo);
        $this->assertEntrou();

        $this->_session = [];
        $this->entrar(codigo: $codigo);
        $this->assertRecusado();
    }

    /**
     * @param string $email
     * @return \App\Model\Entity\User
     */
    private function criarUsuario(string $email): User
    {
        $users = $this->fetchTable(UsersTable::class);
        $user = $users->newEntity(['username' => strstr($email, '@', true), 'email' => $email, 'password' => $this->senha]);
        $user->tfa_ativo = true;
        $user->tfa_secret = $email === self::EMAIL ? $this->segredo : (new Google2FA())->generateSecretKey();

        return $users->saveOrFail($user);
    }

    /**
     * Um POST de login; sem argumentos, com tudo certo.
     *
     * @param string $email
     * @param string|null $senha
     * @param mixed $codigo Falso usa o código certo de agora; nulo não manda o campo.
     * @param string $ip
     * @return void
     */
    private function entrar(
        string $email = self::EMAIL,
        ?string $senha = null,
        mixed $codigo = false,
        string $ip = '203.0.113.1',
    ): void {
        $dados = ['email' => $email, 'password' => $senha ?? $this->senha];
        if ($codigo !== null) {
            $dados['2fa'] = $codigo === false ? $this->codigoCerto() : $codigo;
        }

        // configRequest() soma ao que já estava configurado, e aqui há vários POSTs por teste.
        $this->_request = [];
        $this->configRequest(['environment' => ['HTTPS' => 'on', 'REMOTE_ADDR' => $ip]]);
        $this->enableCsrfToken(Application::nomeCookieCsrf());
        $this->post('https://localhost/users/login', $dados);
    }

    /**
     * @return string
     */
    private static function senhaErrada(): string
    {
        return bin2hex(random_bytes(8));
    }

    /**
     * @return string
     */
    private function codigoCerto(): string
    {
        return (new Google2FA())->getCurrentOtp($this->segredo);
    }

    /**
     * Com o formato certo e fora dos intervalos aceitos.
     *
     * @return string
     */
    private function codigoErrado(): string
    {
        $totp = new Google2FA();
        $agora = $totp->getTimestamp();
        $aceitos = array_map(
            fn(int $passo): string => $totp->oathTotp($this->segredo, $agora + $passo),
            range(-2, 3),
        );
        $codigo = 0;
        do {
            $errado = sprintf('%06d', $codigo++);
        } while (in_array($errado, $aceitos, true));

        return $errado;
    }

    /**
     * Esquece o último código aceito, para o teste entrar de novo sem esperar 30 segundos.
     *
     * @return void
     */
    private function liberarCodigoUsado(): void
    {
        $this->fetchTable(UsersTable::class)->updateAll(['tfa_ultimo_passo' => null], ['email' => self::EMAIL]);
    }

    /**
     * @return void
     */
    private function assertRecusado(): void
    {
        $this->assertResponseOk();
        $this->assertResponseContains(self::MENSAGEM);
        $this->assertArrayNotHasKey('Auth', $_SESSION);
    }

    /**
     * @return void
     */
    private function assertEntrou(): void
    {
        $this->assertRedirect(['controller' => 'Pages', 'action' => 'home']);
        $this->assertSame(self::EMAIL, ($_SESSION['Auth'] ?? null)?->email);
    }
}
