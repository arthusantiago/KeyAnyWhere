<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Application;
use App\Controller\RecuperacaoSenhaController;
use App\Log\Seguranca;
use App\Model\Entity\User;
use App\Model\Table\LoginTentativasTable;
use App\Model\Table\RecuperacoesSenhaTable;
use App\Model\Table\UsersTable;
use App\Service\EnviadorRecuperacaoSenhaInterface;
use App\Service\EnviadorRecuperacaoSenhaSmtp;
use App\Test\TestCase\Log\CapturaLogSegurancaTrait;
use ArrayObject;
use Cake\Core\Configure;
use Cake\Event\EventManager;
use Cake\I18n\I18n;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Cake\TestSuite\TestEmailTransport;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * App\Controller\RecuperacaoSenhaController Test Case
 *
 * @uses \App\Controller\RecuperacaoSenhaController
 */
class RecuperacaoSenhaControllerTest extends TestCase
{
    use IntegrationTestTrait;
    use EmailTrait;
    use CsrfTestTrait;
    use AuthenticatedTestTrait;
    use CapturaLogSegurancaTrait;
    use ConfiguracaoKawIsoladaTrait;

    private const EMAIL = 'usuario.fixture@example.com';

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.Sessions',
        'app.Auditorias',
        'app.EventosSeguranca',
        'app.RecuperacoesSenha',
        'app.RecuperacoesSenhaPedidos',
        'app.LoginTentativas',
    ];

    private EnviadorRecuperacaoSenhaInterface $enviador;

    private string $credencialInicial;

    /**
     * O que o enviador de teste recebeu: `recuperacao:<id>` e `aviso:<id>`.
     *
     * @var \ArrayObject<int, string>
     */
    private ArrayObject $envios;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->enableSecurityToken();
        $this->envios = new ArrayObject();
        $this->usarEnviador(true);
        $this->credencialInicial = self::novaSenha();
        $this->users()->updateAll(
            ['password' => password_hash($this->credencialInicial, PASSWORD_BCRYPT)],
            ['id' => 1],
        );
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Log::drop('captura_erros');
        parent::tearDown();
    }

    /**
     * Troca o enviador como um plugin faria.
     *
     * @param bool $disponivel
     * @param \Closure|null $aoEnviar Roda no envio; o retorno dela é o do envio.
     * @return void
     */
    private function usarEnviador(bool $disponivel, ?Closure $aoEnviar = null): void
    {
        $envios = $this->envios;
        $this->enviador = new class ($disponivel, $envios, $aoEnviar) implements EnviadorRecuperacaoSenhaInterface {
            /**
             * @param bool $disponivel
             * @param \ArrayObject<int, string> $envios
             * @param \Closure|null $aoEnviar
             */
            public function __construct(
                private bool $disponivel,
                private ArrayObject $envios,
                private ?Closure $aoEnviar,
            ) {
            }

            /**
             * @return bool
             */
            public function disponivel(): bool
            {
                return $this->disponivel;
            }

            /**
             * @param \App\Model\Entity\User $user
             * @return bool
             */
            public function enviarRecuperacao(User $user): bool
            {
                $this->envios->append('recuperacao:' . $user->id);

                return $this->aoEnviar === null || ($this->aoEnviar)();
            }

            /**
             * @param \App\Model\Entity\User $user
             * @return bool
             */
            public function avisarSenhaAlterada(User $user): bool
            {
                $this->envios->append('aviso:' . $user->id);

                return $this->aoEnviar === null || ($this->aoEnviar)();
            }
        };
        $this->mockService(EnviadorRecuperacaoSenhaInterface::class, fn() => $this->enviador);
    }

    /**
     * O que o servidor faz depois de enviar a resposta (Server::emit()), que o teste de integração não chama.
     *
     * @return void
     */
    private function terminarRequisicao(): void
    {
        EventManager::instance()->dispatch('Server.terminate');
        EventManager::instance()->off('Server.terminate');
    }

    /**
     * @param mixed $email
     * @return void
     */
    private function pedir(mixed $email): void
    {
        $this->post('/users/esqueci-senha', ['email' => $email]);
    }

    /**
     * @return \App\Model\Table\UsersTable
     */
    private function users(): UsersTable
    {
        $users = $this->getTableLocator()->get('Users');
        $this->assertInstanceOf(UsersTable::class, $users);

        return $users;
    }

    /**
     * @return \App\Model\Table\RecuperacoesSenhaTable
     */
    private function links(): RecuperacoesSenhaTable
    {
        $links = $this->getTableLocator()->get('RecuperacoesSenha');
        $this->assertInstanceOf(RecuperacoesSenhaTable::class, $links);

        return $links;
    }

    /**
     * @return string O token de um link novo do usuário 1.
     */
    private function criarToken(): string
    {
        return (string)$this->links()->criarToken($this->users()->get(1));
    }

    /**
     * Sessão de quem já abriu o link.
     *
     * @param string $token
     * @return void
     */
    private function abrirLinkNaSessao(string $token): void
    {
        $this->session([RecuperacaoSenhaController::SESSAO => hash('sha256', $token)]);
    }

    /**
     * @param string $senha
     * @return bool
     */
    private function senhaAtualEh(string $senha): bool
    {
        return password_verify($senha, $this->users()->get(1)->password);
    }

    /**
     * @return string
     */
    private static function novaSenha(): string
    {
        return 'Aa1!' . bin2hex(random_bytes(8));
    }

    /**
     * @return void
     */
    public function testLoginMostraOLinkSoComOEnvioDisponivel(): void
    {
        $this->get('/users/login');
        $this->assertResponseContains('href="/users/esqueci-senha"');

        $this->usarEnviador(false);
        $this->get('/users/login');
        $this->assertResponseOk();
        $this->assertResponseNotContains('esqueci-senha');
    }

    /**
     * @return void
     */
    public function testTelaDoPedido(): void
    {
        $this->get('/users/esqueci-senha');

        $this->assertResponseOk();
        $this->assertResponseContains('name="email"');
        $this->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertHeaderContains('Cache-Control', 'no-store');
    }

    /**
     * @return void
     */
    public function testSemEnvioDisponivelNaoHaPedido(): void
    {
        $this->usarEnviador(false);

        $this->get('/users/esqueci-senha');
        $this->assertRedirect('/users/login');
        $this->assertFlashMessage('A recuperação de senha não está disponível. Fale com o administrador do sistema.');
        $this->pedir(self::EMAIL);
        $this->assertRedirect('/users/login');
        $this->terminarRequisicao();

        $this->assertCount(0, $this->envios);
        $this->assertSame(0, $this->getTableLocator()->get('RecuperacoesSenhaPedidos')->find()->count());
    }

    /**
     * Conta existente, inexistente, e-mail inválido e limite atingido: a mesma resposta, e nenhum envio
     * antes de ela sair.
     *
     * @return void
     */
    public function testRespostaSempreIgualEEnvioSoDepoisDela(): void
    {
        $respostas = [];
        $emails = [self::EMAIL, 'ninguem@example.com', 'isto não é e-mail', ['a' => 'b'], null];
        foreach ([...$emails, ...array_fill(0, 6, self::EMAIL)] as $email) {
            $this->pedir($email);
            $respostas[] = [
                $this->_response?->getStatusCode(),
                (string)$this->_response?->getHeaderLine('Location'),
                (string)$this->_response?->getBody(),
                $_SESSION['Flash'] ?? null,
            ];
            $this->assertCount(0, $this->envios);
        }

        $this->assertSame(302, $respostas[0][0]);
        $this->assertStringEndsWith('/users/esqueci-senha', $respostas[0][1]);
        $this->assertNotEmpty($respostas[0][3]);
        foreach ($respostas as $resposta) {
            $this->assertEquals($respostas[0], $resposta);
        }

        // 7 pedidos para a conta; o limite dela é 5.
        $this->terminarRequisicao();
        $this->assertSame(array_fill(0, 5, 'recuperacao:1'), $this->envios->getArrayCopy());
    }

    /**
     * Como no login, o e-mail vale com espaços e maiúsculas.
     *
     * @return void
     */
    public function testPedidoNormalizaOEmail(): void
    {
        $this->pedir('  Usuario.Fixture@Example.com ');
        $this->terminarRequisicao();

        $this->assertSame(['recuperacao:1'], $this->envios->getArrayCopy());
    }

    /**
     * @return void
     */
    public function testEventosDoPedidoSemOEmail(): void
    {
        $this->pedir(self::EMAIL);
        $this->terminarRequisicao();

        $linha = $this->logSeguranca(Seguranca::RECUPERACAO_SENHA_PEDIDA);
        $this->assertSame('notice', $linha['nivel']);
        $this->assertSame(1, $linha['contexto']['conta_id']);

        for ($i = 0; $i < 5; $i++) {
            $this->pedir(self::EMAIL);
        }
        $this->terminarRequisicao();
        $linha = $this->logSeguranca(Seguranca::RECUPERACAO_SENHA_LIMITE);
        $this->assertSame('warning', $linha['nivel']);
        $this->assertStringNotContainsString(self::EMAIL, (string)json_encode($this->logsSeguranca()));

        $eventos = $this->getTableLocator()->get('EventosSeguranca')->find();
        $this->assertSame(6, $eventos->where(['usuario_id' => 1])->count());
    }

    /**
     * Uma falha no envio não aparece para a pessoa e não leva o e-mail dela para o log.
     *
     * @return void
     */
    public function testFalhaNoEnvioSoVaiParaOLog(): void
    {
        Log::setConfig('captura_erros', ['className' => ArrayLog::class, 'levels' => ['error']]);
        $this->usarEnviador(true, fn() => throw new RuntimeException('550 <' . self::EMAIL . '> recusado'));
        $this->pedir(self::EMAIL);
        $this->terminarRequisicao();
        $this->usarEnviador(true, fn() => false);
        $this->pedir(self::EMAIL);
        $this->terminarRequisicao();

        $engine = Log::engine('captura_erros');
        $this->assertInstanceOf(ArrayLog::class, $engine);
        $linhas = $engine->read();
        $this->assertCount(2, $linhas);
        $this->assertStringNotContainsString(self::EMAIL, implode("\n", $linhas));
    }

    /**
     * Fora do PHP-FPM a requisição só termina depois do envio: o atendimento dura o mesmo mínimo, exista a
     * conta ou não.
     *
     * @param string $email
     * @return void
     */
    #[DataProvider('contaExistenteOuNao')]
    public function testDuracaoMinimaDoAtendimento(string $email): void
    {
        Configure::write('Kaw.RecuperacaoSenha.duracaoMinima', 0.3);
        $this->pedir($email);

        $inicio = microtime(true);
        $this->terminarRequisicao();
        $this->assertGreaterThanOrEqual(0.3, microtime(true) - $inicio);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function contaExistenteOuNao(): array
    {
        return ['existe' => [self::EMAIL], 'não existe' => ['ninguem@example.com']];
    }

    /**
     * O ataque do cabeçalho Host forjado, com o enviador SMTP de verdade: sem o endereço configurado não
     * sai e-mail nenhum; com ele, o link é o da instalação.
     *
     * @return void
     */
    public function testHostForjadoNuncaVaiParaOLink(): void
    {
        $urlOriginal = Configure::read('App.fullBaseUrlConfigurada');
        $perfilOriginal = Mailer::getConfig('default');
        Mailer::drop('default');
        Mailer::setConfig('default', ['transport' => 'default', 'from' => 'kaw@example.com']);
        $this->mockService(EnviadorRecuperacaoSenhaInterface::class, fn() => new EnviadorRecuperacaoSenhaSmtp());
        $this->configRequest([
            'headers' => ['Host' => 'atacante.example'],
            'environment' => ['HTTP_HOST' => 'atacante.example', 'HTTP_X_FORWARDED_HOST' => 'atacante.example'],
        ]);

        try {
            Configure::write('App.fullBaseUrlConfigurada', null);
            Configure::write('App.fullBaseUrl', 'http://atacante.example');
            $this->pedir(self::EMAIL);
            $this->terminarRequisicao();
            $this->assertNoMailSent();
            $this->assertSame(0, $this->links()->find()->count());

            Configure::write('App.fullBaseUrlConfigurada', 'https://senhas.example.com');
            $this->pedir(self::EMAIL);
            $this->terminarRequisicao();
            $this->assertMailCount(1);
            $mensagem = TestEmailTransport::getMessages()[0];
            foreach ([$mensagem->getBodyText(), $mensagem->getBodyHtml()] as $corpo) {
                $this->assertStringContainsString('https://senhas.example.com/users/redefinir-senha/', $corpo);
                $this->assertStringNotContainsString('atacante', $corpo);
            }
        } finally {
            Configure::write('App.fullBaseUrlConfigurada', $urlOriginal);
            Configure::write('App.fullBaseUrl', 'http://localhost');
            Mailer::drop('default');
            Mailer::setConfig('default', $perfilOriginal);
        }
    }

    /**
     * O primeiro acesso guarda só o hash na sessão e segue, por refresh, para o endereço sem o token; não
     * consome o link.
     *
     * @return void
     */
    public function testPrimeiroAcessoTiraOTokenDoEndereco(): void
    {
        $token = $this->criarToken();
        $this->get('/users/redefinir-senha/' . $token);

        $this->assertResponseOk();
        $this->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertHeaderContains('Cache-Control', 'no-store');
        $this->assertResponseContains('http-equiv="refresh" content="0;url=/users/redefinir-senha"');
        $this->assertResponseNotContains($token);
        $this->assertSession(hash('sha256', $token), RecuperacaoSenhaController::SESSAO);
        $this->assertStringNotContainsString($token, (string)json_encode($_SESSION));
        $this->assertNotNull($this->links()->validarToken($token));

        $this->abrirLinkNaSessao($token);
        $this->get('/users/redefinir-senha');
        $this->assertResponseOk();
        $this->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertResponseContains('name="password"');
        $this->assertResponseNotContains($token);
        $this->assertResponseNotContains(hash('sha256', $token));
    }

    /**
     * @return void
     */
    public function testLinkQueNaoVale(): void
    {
        $this->abrirLinkNaSessao($this->criarToken());
        $this->get('/users/redefinir-senha/' . str_repeat('a', 64));
        $this->assertResponseContains('content="0;url=/users/redefinir-senha"');
        $this->assertArrayNotHasKey('tokenHash', $_SESSION['Kaw']['RecuperacaoSenha'] ?? []);

        $this->_session = [];
        foreach ([[], [RecuperacaoSenhaController::SESSAO => str_repeat('b', 64)]] as $sessao) {
            $this->session($sessao);
            $this->get('/users/redefinir-senha');
            $this->assertRedirect('/users/esqueci-senha');
            $this->assertFlashMessage('O link de recuperação de senha não é válido ou já venceu. Peça um novo.');
            $this->post('/users/redefinir-senha', ['password' => self::novaSenha()]);
            $this->assertRedirect('/users/esqueci-senha');
        }
        $this->assertTrue($this->senhaAtualEh($this->credencialInicial));
    }

    /**
     * Troca a senha, encerra todas as sessões, cancela os outros links, avisa a pessoa e não faz login nem
     * mexe no segundo fator.
     *
     * @return void
     */
    public function testRedefineASenha(): void
    {
        $antes = $this->users()->get(1);
        $token = $this->criarToken();
        $this->criarToken();
        $this->loginAsUser(['email' => self::EMAIL]);
        $this->abrirLinkNaSessao($token);
        $senha = self::novaSenha();

        $this->post('/users/redefinir-senha', ['password' => $senha]);

        $this->assertRedirect('/users/login');
        $this->assertFlashMessage('Senha alterada. Entre com a nova senha e o código do segundo fator.');
        $this->assertTrue($this->senhaAtualEh($senha));
        $this->assertSame(0, $this->links()->find()->count());
        $this->assertSame(0, $this->getTableLocator()->get('Sessions')->find()->where(['user_id' => 1])->count());
        $this->assertArrayNotHasKey('Auth', $_SESSION);
        $this->assertArrayNotHasKey('tokenHash', $_SESSION['Kaw']['RecuperacaoSenha'] ?? []);
        $depois = $this->users()->get(1);
        $this->assertSame($antes->getOriginal('tfa_secret'), $depois->getOriginal('tfa_secret'));
        $this->assertSame($antes->tfa_ativo, $depois->tfa_ativo);

        $this->assertCount(0, $this->envios);
        $this->terminarRequisicao();
        $this->assertSame(['aviso:1'], $this->envios->getArrayCopy());
        $linha = $this->logSeguranca(Seguranca::SENHA_REDEFINIDA);
        $this->assertSame(1, $linha['contexto']['conta_id']);
        $this->assertStringNotContainsString($token, (string)json_encode($linha));

        // O link usado não troca a senha de novo.
        $this->_session = [];
        $this->abrirLinkNaSessao($token);
        $this->post('/users/redefinir-senha', ['password' => self::novaSenha()]);
        $this->assertRedirect('/users/esqueci-senha');
        $this->assertTrue($this->senhaAtualEh($senha));
    }

    /**
     * Quem foi bloqueado por errar a senha antiga entra com a nova; o limite do segundo fator continua.
     *
     * @return void
     */
    public function testTrocaLiberaAContagemDeSenhas(): void
    {
        $tentativas = $this->fetchTable(LoginTentativasTable::class);
        for ($i = 1; $i <= 10; $i++) {
            $tentativas->registrarSenha('203.0.113.' . $i, self::EMAIL);
        }
        for ($i = 1; $i <= 5; $i++) {
            $tentativas->registrarCodigo('203.0.113.' . $i, 1);
        }

        $this->abrirLinkNaSessao($this->criarToken());
        $this->post('/users/redefinir-senha', ['password' => self::novaSenha()]);
        $this->assertRedirect('/users/login');

        $this->assertTrue($tentativas->registrarSenha('203.0.113.99', self::EMAIL));
        $this->assertFalse($tentativas->registrarCodigo('203.0.113.99', 1));
    }

    /**
     * Depois da troca, a senha nova sozinha não entra: o login continua exigindo o segundo fator.
     *
     * @return void
     */
    public function testLoginDepoisDaTrocaExigeOSegundoFator(): void
    {
        $this->abrirLinkNaSessao($this->criarToken());
        $senha = self::novaSenha();
        $this->post('/users/redefinir-senha', ['password' => $senha]);
        $this->assertRedirect('/users/login');
        $this->_session = [];

        $debugOriginal = Configure::read('debug');
        Configure::write('debug', false);
        $this->configRequest(['environment' => ['HTTPS' => 'on']]);
        $this->enableCsrfToken(Application::nomeCookieCsrf());
        try {
            $this->post('https://localhost/users/login', [
                'email' => self::EMAIL,
                'password' => $senha,
                '2fa' => '',
            ]);
        } finally {
            Configure::write('debug', $debugOriginal);
        }
        $this->assertResponseContains('Credenciais de acesso incorretas');
        $this->assertArrayNotHasKey('Auth', $_SESSION);
    }

    /**
     * A senha recusada não gasta o link nem encerra sessões.
     *
     * @param mixed $senha
     * @return void
     */
    #[DataProvider('senhasRecusadas')]
    public function testSenhaRecusadaNaoGastaOLink(mixed $senha): void
    {
        $token = $this->criarToken();
        $this->abrirLinkNaSessao($token);
        $this->post('/users/redefinir-senha', ['password' => $senha]);

        $this->assertResponseOk();
        $this->assertResponseContains('A senha não foi alterada');
        $this->assertResponseContains('<li>');
        $this->assertResponseContains('name="password"');
        $this->assertNotNull($this->links()->validarToken($token));
        $this->assertTrue($this->senhaAtualEh($this->credencialInicial));
        $this->terminarRequisicao();
        $this->assertCount(0, $this->envios);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function senhasRecusadas(): array
    {
        return [
            'vazia' => [''],
            'curta' => ['Aa1!aaaaaaa'],
            'sem número nem símbolo' => ['somenteletrasaqui'],
            'array' => [['x']],
        ];
    }

    /**
     * Só a senha é gravada: outro campo no POST não muda a conta.
     *
     * @return void
     */
    public function testOutrosCamposDoPostSaoIgnorados(): void
    {
        $this->abrirLinkNaSessao($this->criarToken());
        $this->post('/users/redefinir-senha', [
            'password' => self::novaSenha(),
            'email' => 'atacante@example.com',
            'root' => '0',
        ]);

        $user = $this->users()->get(1);
        $this->assertSame(self::EMAIL, $user->email);
        $this->assertTrue($user->root);
    }

    /**
     * Com a configuração inicial por terminar (primeiro usuário sem o segundo fator ativo), nada funciona:
     * nem o link no login, nem o pedido, nem um link já criado.
     *
     * @return void
     */
    public function testSemRecuperacaoAntesDaConfiguracaoInicial(): void
    {
        $token = $this->criarToken();
        $this->users()->updateAll(['tfa_ativo' => false], ['id' => 1]);

        $this->pedir(self::EMAIL);
        $this->assertRedirect('/users/login');
        $this->terminarRequisicao();
        $this->assertCount(0, $this->envios);

        $this->get('/users/redefinir-senha/' . $token);
        $this->assertRedirect('/users/login');
        $this->abrirLinkNaSessao($token);
        $this->post('/users/redefinir-senha', ['password' => self::novaSenha()]);
        $this->assertRedirect('/users/login');
        $this->assertTrue($this->senhaAtualEh($this->credencialInicial));
    }

    /**
     * @return void
     */
    public function testTelasEmEspanhol(): void
    {
        $original = I18n::getLocale();
        I18n::setLocale('es');
        try {
            $this->get('/users/login');
            $this->assertResponseContains('Olvidé mi contraseña');
            $this->get('/users/esqueci-senha');
            $this->assertResponseContains('Enviar enlace');
            $this->abrirLinkNaSessao($this->criarToken());
            $this->get('/users/redefinir-senha');
            $this->assertResponseContains('Guardar nueva contraseña');
        } finally {
            I18n::setLocale($original);
        }
    }

    /**
     * O link vale só para a conta que o pediu, mesmo havendo outras.
     *
     * @return void
     */
    public function testOLinkSoMexeNaContaDele(): void
    {
        $outra = $this->users()->newEntity([
            'username' => 'outra.pessoa',
            'email' => 'outra@example.com',
            'password' => $this->credencialInicial,
        ]);
        $outra->tfa_secret = 'SEGREDOTESTEFAKE234567';
        $this->users()->saveOrFail($outra);
        $doPrimeiro = $this->criarToken();
        $token = (string)$this->links()->criarToken($outra);
        $this->abrirLinkNaSessao($token);
        $senha = self::novaSenha();

        $this->post('/users/redefinir-senha', ['password' => $senha]);

        $this->assertRedirect('/users/login');
        $this->assertTrue(password_verify($senha, $this->users()->get($outra->id)->password));
        $this->assertTrue($this->senhaAtualEh($this->credencialInicial));
        $this->assertNotNull($this->links()->validarToken($doPrimeiro));
        $this->terminarRequisicao();
        $this->assertSame(['aviso:' . $outra->id], $this->envios->getArrayCopy());
    }

    /**
     * Mudar maiúsculas ou espaços não contorna o limite da conta.
     *
     * @return void
     */
    public function testLimiteIgnoraMaiusculasEEspacos(): void
    {
        $variacoes = [self::EMAIL, strtoupper(self::EMAIL), ucfirst(self::EMAIL), ' ' . self::EMAIL];
        foreach ([...$variacoes, ...$variacoes] as $email) {
            $this->pedir($email);
        }
        $this->terminarRequisicao();

        $this->assertCount(5, $this->envios);
    }

    /**
     * @return void
     */
    public function testMetodosHttpNaoAceitos(): void
    {
        $this->post('/users/redefinir-senha/' . $this->criarToken(), ['password' => self::novaSenha()]);
        $this->assertResponseCode(405);
        $this->put('/users/esqueci-senha', ['email' => self::EMAIL]);
        $this->assertResponseCode(405);
        $this->assertTrue($this->senhaAtualEh($this->credencialInicial));
    }

    /**
     * Trocar a senha em "Minha conta" também avisa a pessoa: é por aqui que quem achou uma sessão aberta
     * trocaria a senha do dono.
     *
     * @return void
     */
    public function testMinhaContaAvisaQuandoASenhaMuda(): void
    {
        $this->loginAsUser();

        $this->post('/users/minha-conta', $this->dadosDaConta());
        $this->terminarRequisicao();
        $this->assertSame([], $this->envios->getArrayCopy(), 'Sem trocar a senha não há aviso.');

        $this->post('/users/minha-conta', $this->dadosDaConta() + ['password' => self::novaSenha()]);
        $this->assertSame([], $this->envios->getArrayCopy(), 'O aviso só sai depois da resposta.');
        $this->terminarRequisicao();

        $this->assertSame(['aviso:1'], $this->envios->getArrayCopy());
    }

    /**
     * A senha trocada pelo administrador na edição do usuário avisa o dono da conta.
     *
     * @return void
     */
    public function testEdicaoDoUsuarioAvisaQuandoASenhaMuda(): void
    {
        $this->loginAsUser(['root' => true]);

        $this->post('/users/edit/1', $this->dadosDaConta());
        $this->terminarRequisicao();
        $this->assertSame([], $this->envios->getArrayCopy(), 'Sem trocar a senha não há aviso.');

        $this->post('/users/edit/1', $this->dadosDaConta() + ['password' => self::novaSenha()]);
        $this->terminarRequisicao();

        $this->assertSame(['aviso:1'], $this->envios->getArrayCopy());
    }

    /**
     * Uma senha recusada não foi trocada: não há aviso.
     *
     * @return void
     */
    public function testSenhaRecusadaNaoAvisa(): void
    {
        $this->loginAsUser();

        $this->post('/users/minha-conta', $this->dadosDaConta() + ['password' => 'curta']);
        $this->terminarRequisicao();

        $this->assertSame([], $this->envios->getArrayCopy());
    }

    /**
     * Sem envio configurado, a troca funciona e não gera erro no log.
     *
     * @return void
     */
    public function testTrocaSemEnvioConfiguradoNaoTentaAvisar(): void
    {
        $this->usarEnviador(false);
        $this->loginAsUser();

        $this->post('/users/minha-conta', $this->dadosDaConta() + ['password' => self::novaSenha()]);
        $this->terminarRequisicao();

        $this->assertRedirect(['controller' => 'Users', 'action' => 'login']);
        $this->assertSame([], $this->envios->getArrayCopy());
    }

    /**
     * O que os formulários "Minha conta" e de edição sempre enviam.
     *
     * @return array<string, string>
     */
    private function dadosDaConta(): array
    {
        return ['username' => 'outro_nome', 'email' => self::EMAIL];
    }
}
