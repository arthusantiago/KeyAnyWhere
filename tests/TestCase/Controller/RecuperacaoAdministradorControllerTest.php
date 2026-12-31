<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Controller\RecuperacaoAdministradorController;
use App\Criptografia\Criptografia;
use App\Log\Seguranca;
use App\Model\Entity\User;
use App\Model\Table\AuditoriasTable;
use App\Model\Table\LinksRecuperacaoAdministradorTable;
use App\Model\Table\LoginTentativasTable;
use App\Model\Table\SessionsTable;
use App\Service\EnviadorRecuperacaoSenhaInterface;
use App\Service\EnviadorRecuperacaoSenhaSmtp;
use App\Service\RecuperacaoAdministrador;
use App\Service\RecuperacaoAdministradorLink;
use App\Service\RecuperacaoSenha;
use App\Test\TestCase\Log\CapturaLogSegurancaTrait;
use App\Test\TestCase\Service\RecuperacaoAdministradorTrait;
use ArrayObject;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\Http\Session;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\ORM\Query\SelectQuery;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Closure;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;

/**
 * A tela do link que devolve o acesso ao administrador.
 *
 * @uses \App\Controller\RecuperacaoAdministradorController
 * @uses \App\Service\RecuperacaoAdministradorLink
 */
class RecuperacaoAdministradorControllerTest extends TestCase
{
    use AuthenticatedTestTrait;
    use CapturaLogSegurancaTrait;
    use CsrfTestTrait;
    use IntegrationTestTrait;
    use RecuperacaoAdministradorTrait;

    private const TELA = '/users/recuperar-administrador';

    private const RECUSA = 'O link para recuperar o acesso não é válido, já venceu ou já foi usado.';

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.Sessions',
        'app.Configuracoes',
        'app.Auditorias',
        'app.EventosSeguranca',
        'app.LoginTentativas',
        'app.RecuperacoesSenha',
        'app.LinksRecuperacaoAdministrador',
    ];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->enableSecurityToken();
        $this->prepararAdministrador();
    }

    /**
     * Leva a sessão para a próxima requisição, como o navegador faria.
     *
     * @return void
     */
    private function manterSessao(): void
    {
        $sessao = $_SESSION;
        $this->_session = [];
        $this->session($sessao);
    }

    /**
     * @param string $token
     * @return void
     */
    private function abrirLink(string $token): void
    {
        $this->get(self::TELA . '/' . $token);
        $this->assertResponseOk();
        $this->manterSessao();
    }

    /**
     * @param array<string, mixed> $dados
     * @return void
     */
    private function enviar(array $dados): void
    {
        $this->post(self::TELA, $dados);
        $this->manterSessao();
    }

    /**
     * Abre o link e passa pela senha.
     *
     * @param string $token
     * @param string|null $senha Nula: a atual do administrador.
     * @return string O segredo novo mostrado.
     */
    private function chegarAoCelular(string $token, ?string $senha = null): string
    {
        $this->abrirLink($token);
        $this->enviar(['password' => $senha ?? $this->senha]);
        $this->assertRedirect(self::TELA);
        $this->get(self::TELA);
        $this->manterSessao();
        $this->assertResponseOk();
        $corpo = (string)$this->_response?->getBody();
        if (preg_match('#<code id="chave2FA"[^>]*>([A-Z2-7 ]+)</code>#', $corpo, $partes) !== 1) {
            $this->fail($corpo);
        }

        return str_replace(' ', '', $partes[1]);
    }

    /**
     * @param string $segredo
     * @return string
     */
    private function codigo(string $segredo): string
    {
        return (new Google2FA())->getCurrentOtp($segredo);
    }

    /**
     * Com o formato certo e fora dos intervalos aceitos.
     *
     * @param string $segredo
     * @return string
     */
    private function codigoErrado(string $segredo): string
    {
        $totp = new Google2FA();
        $agora = $totp->getTimestamp();
        $aceitos = array_map(fn(int $i): string => $totp->oathTotp($segredo, $agora + $i), range(-2, 3));
        $codigo = 0;
        while (in_array(sprintf('%06d', $codigo), $aceitos, true)) {
            $codigo++;
        }

        return sprintf('%06d', $codigo);
    }

    /**
     * Relê do banco: o segredo do 2FA continua o antigo, a senha, a mesma, e o link, em aberto.
     *
     * @return void
     */
    private function assertNadaMudou(): void
    {
        $this->assertSame($this->segredoAntigo, $this->administrador()->descripSecret2FA());
        $this->assertTrue((new DefaultPasswordHasher())->check($this->senha, $this->administrador()->password));
    }

    /**
     * @return void
     */
    private function assertLinkRecusado(): void
    {
        $this->assertRedirect(['controller' => 'Users', 'action' => 'login']);
        $this->assertFlashMessageContains(self::RECUSA);
        $this->assertNull($_SESSION['Kaw']['RecuperacaoAdministrador'] ?? null);
    }

    /**
     * @return void
     */
    public function testOLinkSaiDoEnderecoENuncaFicaNaSessao(): void
    {
        $token = $this->gerarToken();

        $this->get(self::TELA . '/' . $token);

        $this->assertResponseOk();
        $this->assertResponseContains('http-equiv="refresh"');
        $this->assertResponseContains('content="0;url=' . self::TELA . '"');
        $this->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertHeaderContains('Cache-Control', 'no-store');
        $this->assertStringNotContainsString($token, (string)json_encode($_SESSION));
        $this->assertSession(
            ['link' => LinksRecuperacaoAdministradorTable::hash($token)],
            RecuperacaoAdministradorController::SESSAO,
        );
    }

    /**
     * @return void
     */
    public function testRecuperacaoCompleta(): void
    {
        $comum = $this->criarUsuario();
        $sessoes = $this->fetchTable(SessionsTable::class);
        foreach (['do-administrador' => 1, 'do-comum' => $comum->id] as $id => $userId) {
            $sessoes->getConnection()->insert('sessions', [
                'id' => $id,
                'user_id' => $userId,
                'expires' => time() + 3600,
                'created' => '2026-01-01 00:00:00',
                'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $comum = $this->users()->get($comum->id);

        $token = $this->gerarToken();
        $this->abrirLink($token);
        $this->get(self::TELA);
        $this->assertResponseContains('name="password"');
        $this->assertResponseNotContains('chave2FA');

        $segredo = $this->chegarAoCelular($token);
        $this->assertResponseContains('<svg');
        $this->assertNotSame($this->segredoAntigo, $segredo);
        $this->assertStringNotContainsString($segredo, (string)json_encode($_SESSION));
        $this->assertNadaMudou();

        $codigo = $this->codigo($segredo);
        $this->enviar(['codigo' => substr($codigo, 0, 3) . ' ' . substr($codigo, 3)]);

        $this->assertRedirect(['controller' => 'Users', 'action' => 'login']);
        $this->assertFlashMessageContains('Celular novo cadastrado.');
        $this->assertArrayNotHasKey('Auth', $_SESSION);
        $administrador = $this->administrador();
        $this->assertSame($segredo, $administrador->descripSecret2FA());
        // O código foi gasto: não entra no login.
        $this->assertNull($administrador->passoDoCodigo2fa($codigo));
        $this->assertNull($this->linkGravado());
        $this->assertFalse($sessoes->exists(['user_id' => 1]));

        $depois = $this->users()->get($comum->id);
        $this->assertEquals($comum->toArray(), $depois->toArray());
        $this->assertSame($comum->tfa_secret, $depois->tfa_secret);
        $this->assertTrue($sessoes->exists(['user_id' => $comum->id]));

        $linha = $this->logSeguranca(Seguranca::ADMINISTRADOR_RECUPERADO);
        $this->assertSame('alert', $linha['nivel']);
        $this->assertSame(['scope', 'evento', 'conta_id', 'senha_trocada'], array_keys($linha['contexto']));
        $acoes = $this->fetchTable(AuditoriasTable::class)->find()->all()
            ->map(fn($auditoria): string => $auditoria->contexto . '/' . $auditoria->acao)->toList();
        $this->assertContains('recuperacao_administrador/conclusao', $acoes);
        $this->assertContains('user/recuperacao_administrador', $acoes);
    }

    /**
     * @return void
     */
    public function testLinkUsadoNaoValeDeNovo(): void
    {
        $token = $this->gerarToken();
        $segredo = $this->chegarAoCelular($token);
        $this->enviar(['codigo' => $this->codigo($segredo)]);
        // Sem isto, o código aceito agora pouco também anularia o link.
        $this->users()->updateAll(['tfa_ultimo_passo' => null], ['id' => 1]);

        $this->abrirLink($token);
        $this->get(self::TELA);

        $this->assertLinkRecusado();
        $this->assertSame($segredo, $this->administrador()->descripSecret2FA());
    }

    /**
     * O link cancelado (ou trocado por outro) enquanto o código é conferido: o que vale é a leitura feita com a
     * linha do administrador travada.
     *
     * @return void
     */
    public function testLinkCanceladoDuranteAConferencia(): void
    {
        $segredo = $this->chegarAoCelular($this->gerarToken());
        $this->users()->getEventManager()->on(
            'Model.beforeFind',
            function (EventInterface $evento, SelectQuery $query): void {
                if ($query->clause('epilog') !== null) {
                    $this->links()->deleteAll(['user_id' => 1]);
                }
            },
        );

        $this->enviar(['codigo' => $this->codigo($segredo)]);

        $this->assertNull($this->linkGravado());
        $this->assertNadaMudou();
    }

    /**
     * Duas abas na mesma etapa: só a primeira grava.
     *
     * @return void
     */
    public function testDuasAbasSoUmaConclui(): void
    {
        $token = $this->gerarToken();
        $segredo = $this->chegarAoCelular($token);
        $outraAba = $_SESSION;
        $this->enviar(['codigo' => $this->codigo($segredo)]);
        $this->users()->updateAll(['tfa_ultimo_passo' => null], ['id' => 1]);

        $this->_session = [];
        $this->session($outraAba);
        $this->post(self::TELA, ['codigo' => $this->codigo($segredo)]);

        $this->assertLinkRecusado();
    }

    /**
     * @return void
     */
    public function testLinkVencido(): void
    {
        $segredo = $this->chegarAoCelular($this->gerarToken());
        $expira = new DateTime('@' . $this->linkGravado()?->expires);

        DateTime::setTestNow($expira->subSeconds(1));
        $this->get(self::TELA);
        $this->assertResponseOk();

        DateTime::setTestNow($expira);
        $this->post(self::TELA, ['codigo' => $this->codigo($segredo)]);
        $this->assertLinkRecusado();
        $this->assertNadaMudou();
    }

    /**
     * @return void
     */
    public function testLinkAntigoNaoValeDepoisDeOutro(): void
    {
        $antigo = $this->gerarToken();
        $segredo = $this->chegarAoCelular($antigo);
        $novo = $this->gerarToken();

        $this->post(self::TELA, ['codigo' => $this->codigo($segredo)]);
        $this->assertLinkRecusado();
        $this->assertNadaMudou();

        $this->_session = [];
        $this->chegarAoCelular($novo);
    }

    /**
     * @return void
     */
    public function testLinkCancelado(): void
    {
        $token = $this->gerarToken();
        $segredo = $this->chegarAoCelular($token);
        $this->assertTrue((new RecuperacaoAdministrador())->cancelar($this->administrador()));

        $this->post(self::TELA, ['codigo' => $this->codigo($segredo)]);

        $this->assertLinkRecusado();
        $this->assertSame($this->segredoAntigo, $this->administrador()->descripSecret2FA());
    }

    /**
     * O dono da conta entrou com o celular que diziam perdido, já com o link entregue.
     *
     * @return void
     */
    public function testLoginDoAdministradorAnulaOLinkEntregue(): void
    {
        $token = $this->gerarToken();
        $segredo = $this->chegarAoCelular($token);
        $this->entrarComOCelular();

        $this->post(self::TELA, ['codigo' => $this->codigo($segredo)]);

        $this->assertLinkRecusado();
        $this->assertNadaMudou();
    }

    /**
     * @return void
     */
    public function testLinkQueNaoExiste(): void
    {
        $this->gerarToken();
        foreach ([str_repeat('a', 64), 'x', 'null'] as $token) {
            $this->abrirLink($token);
            $this->get(self::TELA);
            $this->assertLinkRecusado();
        }

        $this->_session = [];
        $this->get(self::TELA);
        $this->assertLinkRecusado();
        $this->post(self::TELA, ['password' => $this->senha]);
        $this->assertLinkRecusado();
    }

    /**
     * Quem recebeu o link sem saber a senha não passa.
     *
     * @return void
     */
    public function testSenhaErradaNaoMostraOCelular(): void
    {
        $this->abrirLink($this->gerarToken());

        $this->enviar(['password' => $this->senha . 'x']);
        $this->assertRedirect(self::TELA);
        $this->assertFlashMessageContains('Senha incorreta.');
        $this->assertSame(1, $this->logSeguranca(Seguranca::LOGIN_CREDENCIAL_INVALIDA)['contexto']['conta_id']);

        // Nem pulando a etapa.
        $this->enviar(['codigo' => '123456']);
        $this->get(self::TELA);
        $this->assertResponseContains('name="password"');
        $this->assertResponseNotContains('chave2FA');
        $this->assertNadaMudou();
    }

    /**
     * O mesmo limite do login: nem a senha certa passa, e o login também fica bloqueado.
     *
     * @return void
     */
    public function testSenhasErradasBloqueiam(): void
    {
        $this->abrirLink($this->gerarToken());
        for ($i = 0; $i < LoginTentativasTable::SENHAS_POR_CONTA; $i++) {
            $this->enviar(['password' => $this->senha . 'x']);
        }

        $this->enviar(['password' => $this->senha]);

        $this->assertFlashMessageContains('Senha incorreta.');
        $this->get(self::TELA);
        $this->assertResponseNotContains('chave2FA');
        $this->assertSame('warning', $this->logSeguranca(Seguranca::LOGIN_BLOQUEADO)['nivel']);
        $this->assertFalse($this->fetchTable(LoginTentativasTable::class)->registrarSenha('203.0.113.9', self::EMAIL));
    }

    /**
     * @return void
     */
    public function testSenhaAusenteNaoGastaTentativa(): void
    {
        $this->abrirLink($this->gerarToken());
        for ($i = 0; $i < LoginTentativasTable::SENHAS_POR_CONTA; $i++) {
            $this->enviar(['password' => ['x']]);
        }

        $this->enviar(['password' => $this->senha]);
        $this->get(self::TELA);
        $this->assertResponseContains('chave2FA');
    }

    /**
     * @return void
     */
    public function testCodigoErradoNaoGravaOSegredo(): void
    {
        $segredo = $this->chegarAoCelular($this->gerarToken());

        $this->enviar(['codigo' => $this->codigoErrado($segredo)]);
        $this->assertSame('notice', $this->logSeguranca(Seguranca::LOGIN_2FA_INVALIDO)['nivel']);

        foreach ([$this->codigoErrado($segredo), '12345', '', $this->codigo($this->segredoAntigo)] as $codigo) {
            $this->enviar(['codigo' => $codigo]);
            $this->assertRedirect(self::TELA);
            $this->assertFlashMessageContains('Código incorreto.');
            $this->assertNadaMudou();
        }
        $this->assertNull($this->administrador()->tfa_ultimo_passo);

        // O mesmo QR Code continua valendo.
        $this->enviar(['codigo' => $this->codigo($segredo)]);
        $this->assertSame($segredo, $this->administrador()->descripSecret2FA());
    }

    /**
     * @return void
     */
    public function testCodigosErradosBloqueiam(): void
    {
        $segredo = $this->chegarAoCelular($this->gerarToken());
        for ($i = 0; $i < LoginTentativasTable::CODIGOS_POR_USUARIO; $i++) {
            $this->enviar(['codigo' => $this->codigoErrado($segredo)]);
        }

        $this->enviar(['codigo' => $this->codigo($segredo)]);

        $this->assertFlashMessageContains('Código incorreto.');
        $this->assertNadaMudou();
        $this->assertSame('error', $this->logSeguranca(Seguranca::LOGIN_2FA_BLOQUEADO)['nivel']);
    }

    /**
     * O que não tem o formato de um código é recusado sem gastar tentativa.
     *
     * @return void
     */
    public function testCodigoSemOFormatoNaoGastaTentativa(): void
    {
        $segredo = $this->chegarAoCelular($this->gerarToken());
        for ($i = 0; $i < LoginTentativasTable::CODIGOS_POR_USUARIO; $i++) {
            $this->enviar(['codigo' => '1' . $this->codigo($segredo)]);
            $this->enviar(['codigo' => $this->codigo($segredo) . '1']);
            $this->assertFlashMessageContains('Código incorreto.');
        }
        $this->assertNadaMudou();

        $this->enviar(['codigo' => $this->codigo($segredo)]);
        $this->assertSame($segredo, $this->administrador()->descripSecret2FA());
    }

    /**
     * @return void
     */
    public function testSenhaCertaLiberaOContadorDeSenhas(): void
    {
        $tentativas = $this->fetchTable(LoginTentativasTable::class);
        for ($i = 1; $i < LoginTentativasTable::SENHAS_POR_CONTA; $i++) {
            $this->assertTrue($tentativas->registrarSenha('203.0.113.9', self::EMAIL));
        }

        $this->chegarAoCelular($this->gerarToken());

        $this->assertTrue($tentativas->registrarSenha('203.0.113.9', self::EMAIL));
        $this->assertTrue($tentativas->registrarSenha('203.0.113.9', self::EMAIL));
    }

    /**
     * Quem foi bloqueado no login com o celular antigo entra logo depois de recuperar.
     *
     * @return void
     */
    public function testConcluirLiberaOContadorDeCodigos(): void
    {
        $tentativas = $this->fetchTable(LoginTentativasTable::class);
        for ($i = 1; $i < LoginTentativasTable::CODIGOS_POR_USUARIO; $i++) {
            $this->assertTrue($tentativas->registrarCodigo('203.0.113.9', 1));
        }

        $segredo = $this->chegarAoCelular($this->gerarToken());
        $this->enviar(['codigo' => $this->codigo($segredo)]);
        $this->assertNull($this->linkGravado());

        $this->assertTrue($tentativas->registrarCodigo('203.0.113.9', 1));
        $this->assertTrue($tentativas->registrarCodigo('203.0.113.9', 1));
    }

    /**
     * Trocar a senha no meio do caminho (o dono reagiu) obriga a digitar a nova.
     *
     * @return void
     */
    public function testSenhaTrocadaPedeASenhaDeNovo(): void
    {
        $segredo = $this->chegarAoCelular($this->gerarToken());
        $administrador = $this->administrador();
        $administrador->password = 'Bb2@' . bin2hex(random_bytes(8));
        $this->users()->saveOrFail($administrador);

        $this->enviar(['codigo' => $this->codigo($segredo)]);
        $this->assertSame($this->segredoAntigo, $this->administrador()->descripSecret2FA());
        $this->get(self::TELA);
        $this->assertResponseContains('name="password"');

        // Também na gravação, com a linha travada.
        $this->assertSame(RecuperacaoAdministradorLink::NAO_VALE_MAIS, $this->concluirDireto(
            ['marca' => 'marca da senha antiga', 'senhaNova' => ''],
            $segredo,
        ));
        $this->assertSame($this->segredoAntigo, $this->administrador()->descripSecret2FA());
    }

    /**
     * @return void
     */
    public function testRecuperacaoComOEmailNovo(): void
    {
        $token = $this->gerarToken(emailNovo: 'novo@example.com');
        $segredo = $this->chegarAoCelular($token);
        $this->assertResponseContains('KeyAnyWhere (novo@example.com)');

        $this->enviar(['codigo' => $this->codigo($segredo)]);

        $administrador = $this->administrador();
        $this->assertSame('novo@example.com', $administrador->email);
        $this->assertSame($segredo, $administrador->descripSecret2FA());
    }

    /**
     * @return void
     */
    public function testSemOTokenCsrfRecusa(): void
    {
        $this->abrirLink($this->gerarToken());
        $this->_csrfToken = false;

        $this->post(self::TELA, ['password' => $this->senha]);

        $this->assertResponseCode(403);
    }

    /**
     * @return void
     */
    public function testCampoAMaisNoFormularioRecusa(): void
    {
        $this->abrirLink($this->gerarToken());
        $this->_securityToken = false;

        $this->post(self::TELA, ['password' => $this->senha]);

        $this->assertResponseCode(400);
        $this->assertNadaMudou();
    }

    /**
     * O endereço com o token só abre: não recebe formulário.
     *
     * @return void
     */
    public function testPostNoEnderecoComOTokenRecusa(): void
    {
        $this->post(self::TELA . '/' . $this->gerarToken(), ['password' => $this->senha]);

        $this->assertResponseCode(405);
    }

    /**
     * No navegador que ainda está com o login do administrador, a recuperação encerra esse login.
     *
     * @return void
     */
    public function testConcluirEncerraOLoginDoNavegador(): void
    {
        $this->loginAsUser();
        $segredo = $this->chegarAoCelular($this->gerarToken());
        $this->assertArrayHasKey('Auth', $_SESSION);

        $this->enviar(['codigo' => $this->codigo($segredo)]);

        $this->assertFlashMessageContains('Celular novo cadastrado.');
        $this->assertArrayNotHasKey('Auth', $_SESSION);
    }

    /**
     * Contra a fixação de sessão: o ID muda ao guardar o link e ao acertar a senha, e não ao errar.
     *
     * @return void
     */
    public function testASessaoERenovadaNoLinkENaSenha(): void
    {
        $token = $this->gerarToken();

        $this->assertSame(1, $this->renovacoes(fn() => $this->abrirLink($token)));
        $this->assertSame(0, $this->renovacoes(fn() => $this->enviar(['password' => $this->senha . 'x'])));
        $this->assertSame(1, $this->renovacoes(fn() => $this->enviar(['password' => $this->senha])));
    }

    /**
     * Com `--nova-senha`: a senha e o celular são gravados juntos, só no fim.
     *
     * @return void
     */
    public function testSenhaNovaECelularGravadosJuntos(): void
    {
        $avisos = [];
        $this->usarEnviador(function (User $user) use (&$avisos): void {
            $avisos[] = $user->email;
        });
        $this->abrirLink($this->gerarToken(permiteNovaSenha: true));
        $this->get(self::TELA);
        $this->assertResponseContains('autocomplete="new-password"');
        $this->assertResponseNotContains('Esqueci minha senha');

        $segredo = $this->chegarAoCelular($this->gerarToken(permiteNovaSenha: true), $this->senhaNova);
        $sessao = (string)json_encode($_SESSION);
        $this->assertStringNotContainsString($this->senhaNova, $sessao);
        // Nem o hash dela fica legível.
        $this->assertStringNotContainsString('$2y$', $sessao);
        $this->assertNadaMudou();

        $this->enviar(['codigo' => $this->codigoErrado($segredo)]);
        $this->assertNadaMudou();

        $this->enviar(['codigo' => $this->codigo($segredo)]);
        $administrador = $this->administrador();
        $this->assertTrue((new DefaultPasswordHasher())->check($this->senhaNova, $administrador->password));
        $this->assertSame($segredo, $administrador->descripSecret2FA());
        $this->assertTrue($this->logSeguranca(Seguranca::ADMINISTRADOR_RECUPERADO)['contexto']['senha_trocada']);

        $this->assertSame([], $avisos);
        EventManager::instance()->dispatch('Server.terminate');
        EventManager::instance()->off('Server.terminate');
        $this->assertSame([self::EMAIL], $avisos);
    }

    /**
     * As regras são as do cadastro, e a recusa não passa da etapa da senha.
     *
     * @return void
     */
    public function testSenhaNovaForaDasRegras(): void
    {
        $this->abrirLink($this->gerarToken(permiteNovaSenha: true));

        foreach (['', 'Curta-1!', 'so-letras-sem-numero'] as $senha) {
            $this->enviar(['password' => $senha]);
            $this->assertRedirect(self::TELA);
            $this->assertFlashMessageContains('A senha não foi aceita');
            $this->get(self::TELA);
            $this->manterSessao();
            $this->assertResponseNotContains('chave2FA');
        }
        $this->assertNadaMudou();
    }

    /**
     * O link comum pede a senha atual: uma nova é só uma senha errada, e um campo a mais no formulário não
     * muda a permissão.
     *
     * @return void
     */
    public function testLinkComumNaoAceitaSenhaNova(): void
    {
        $token = $this->gerarToken();
        $this->abrirLink($token);
        $this->get(self::TELA . '?permite_nova_senha=1&nova-senha=1');
        $this->assertResponseContains('autocomplete="current-password"');
        $this->enviar(['password' => $this->senhaNova]);
        $this->assertFlashMessageContains('Senha incorreta.');

        // Mesmo que a etapa da senha deixasse passar, a gravação confere com o link.
        $segredo = $this->chegarAoCelular($token);
        $marca = hash('sha256', $this->administrador()->password);
        $this->assertSame(RecuperacaoAdministradorLink::NAO_VALE_MAIS, $this->concluirDireto(
            ['marca' => $marca, 'senhaNova' => Criptografia::criptografar('$2y$10$outro')],
            $segredo,
        ));
        $this->assertNadaMudou();
    }

    /**
     * O link com senha nova não conclui sem ela.
     *
     * @return void
     */
    public function testLinkComSenhaNovaExigeASenha(): void
    {
        $segredo = $this->chegarAoCelular($this->gerarToken(permiteNovaSenha: true), $this->senhaNova);

        $this->assertSame(RecuperacaoAdministradorLink::NAO_VALE_MAIS, $this->concluirDireto(
            ['marca' => hash('sha256', $this->administrador()->password), 'senhaNova' => ''],
            $segredo,
        ));
        $this->assertNadaMudou();
    }

    /**
     * A senha só muda com aviso por e-mail quando ela de fato mudou.
     *
     * @return void
     */
    public function testSemSenhaNovaNaoAvisa(): void
    {
        $avisos = 0;
        $this->usarEnviador(function () use (&$avisos): void {
            $avisos++;
        });
        $this->abrirLink($this->gerarToken());
        $this->get(self::TELA);
        $this->assertResponseContains('Esqueci minha senha');

        $segredo = $this->chegarAoCelular($this->gerarToken());
        $this->enviar(['codigo' => $this->codigo($segredo)]);
        EventManager::instance()->dispatch('Server.terminate');
        EventManager::instance()->off('Server.terminate');

        $this->assertNull($this->linkGravado());
        $this->assertSame(0, $avisos);
    }

    /**
     * Quem estende o core escuta o evento; um erro de quem escuta desfaz a recuperação inteira.
     *
     * @return void
     */
    public function testEventoDaConclusao(): void
    {
        $ouvidos = new ArrayObject();
        $ouvinte = function (EventInterface $evento) use ($ouvidos): void {
            $ouvidos->append($evento->getData('user')->id);
            if (count($ouvidos) === 1) {
                throw new RuntimeException('falha de quem escuta');
            }
        };
        EventManager::instance()->on(RecuperacaoAdministradorLink::EVENTO_CONCLUIDA, $ouvinte);
        try {
            $segredo = $this->chegarAoCelular($this->gerarToken());
            $this->post(self::TELA, ['codigo' => $this->codigo($segredo)]);
            $this->assertResponseCode(500);
            $this->assertNadaMudou();
            $this->assertNotNull($this->linkGravado());

            $this->post(self::TELA, ['codigo' => $this->codigo($segredo)]);
            $this->assertSame([1, 1], $ouvidos->getArrayCopy());
            $this->assertNull($this->linkGravado());
        } finally {
            EventManager::instance()->off(RecuperacaoAdministradorLink::EVENTO_CONCLUIDA, $ouvinte);
        }
    }

    /**
     * Quem deixou de ser administrador não usa mais o link.
     *
     * @return void
     */
    public function testQuemDeixouDeSerAdministradorNaoUsaOLink(): void
    {
        $segredo = $this->chegarAoCelular($this->gerarToken());
        $this->users()->updateAll(['root' => false], ['id' => 1]);

        $this->post(self::TELA, ['codigo' => $this->codigo($segredo)]);

        $this->assertLinkRecusado();
        $this->assertNadaMudou();
    }

    /**
     * Com a configuração inicial por terminar, o link não abre.
     *
     * @return void
     */
    public function testConfiguracaoInicialPorTerminar(): void
    {
        $this->abrirLink($this->gerarToken());
        $this->users()->updateAll(['tfa_ativo' => false], ['id' => 1]);

        $this->get(self::TELA);

        $this->assertLinkRecusado();
    }

    /**
     * @return void
     */
    public function testTelaEmEspanhol(): void
    {
        $original = I18n::getLocale();
        I18n::setLocale('es');
        try {
            $this->abrirLink($this->gerarToken(permiteNovaSenha: true));
            $this->get(self::TELA);
            $this->assertResponseContains('Cree una contraseña nueva.');
            $this->chegarAoCelular($this->gerarToken());
            $this->assertResponseContains('Registre el celular nuevo');
        } finally {
            I18n::setLocale($original);
        }
    }

    /**
     * Chama a gravação direto, com o segredo e o código certos e o link em aberto do administrador.
     *
     * @param array{marca: string, senhaNova: string} $conferido
     * @param string $segredo
     * @return string
     */
    private function concluirDireto(array $conferido, string $segredo): string
    {
        return (new RecuperacaoAdministradorLink(new RecuperacaoSenha(new EnviadorRecuperacaoSenhaSmtp())))->concluir(
            (string)$this->linkGravado()?->token_hash,
            $conferido + ['segredo' => Criptografia::criptografar($segredo)],
            $this->codigo($segredo),
            '203.0.113.1',
        );
    }

    /**
     * @param \Closure $aoAvisar Recebe o usuário avisado da troca da senha.
     * @return void
     */
    private function usarEnviador(Closure $aoAvisar): void
    {
        $enviador = $this->createStub(EnviadorRecuperacaoSenhaInterface::class);
        $enviador->method('disponivel')->willReturn(true);
        $enviador->method('avisarSenhaAlterada')->willReturnCallback(function (User $user) use ($aoAvisar): bool {
            $aoAvisar($user);

            return true;
        });
        $this->mockService(EnviadorRecuperacaoSenhaInterface::class, fn() => $enviador);
    }

    /**
     * O Session::renew() não faz nada na linha de comando: a sessão da requisição vira uma que conta as chamadas.
     *
     * @param callable(): void $requisicao
     * @return int Quantas vezes o controller renovou a sessão.
     */
    private function renovacoes(callable $requisicao): int
    {
        $sessao = new class extends Session {
            public int $renovacoes = 0;

            /**
             * @return void
             */
            public function renew(): void
            {
                $this->renovacoes++;
            }
        };
        $trocar = function (EventInterface $evento) use ($sessao): void {
            $controller = $evento->getSubject();
            if ($controller instanceof RecuperacaoAdministradorController) {
                $dados = $_SESSION;
                $sessao->start();
                $_SESSION = $dados;
                $controller->setRequest($controller->getRequest()->withAttribute('session', $sessao));
            }
        };
        EventManager::instance()->on('Controller.initialize', ['priority' => 1], $trocar);
        try {
            $requisicao();
        } finally {
            EventManager::instance()->off('Controller.initialize', $trocar);
        }

        return $sessao->renovacoes;
    }
}
