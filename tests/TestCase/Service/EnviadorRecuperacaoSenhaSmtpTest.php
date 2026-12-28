<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Entity\User;
use App\Model\Table\RecuperacoesSenhaTable;
use App\Model\Table\UsersTable;
use App\Service\EnviadorRecuperacaoSenhaSmtp;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\I18n\I18n;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Cake\Mailer\Transport\SmtpTransport;
use Cake\Mailer\TransportFactory;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\TestCase;
use Cake\TestSuite\TestEmailTransport;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Service\EnviadorRecuperacaoSenhaSmtp Test Case
 */
class EnviadorRecuperacaoSenhaSmtpTest extends TestCase
{
    use EmailTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.RecuperacoesSenha',
    ];

    /**
     * @var array<string, mixed>
     */
    private array $original;

    private EnviadorRecuperacaoSenhaSmtp $enviador;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->original = [
            'url' => Configure::read('App.fullBaseUrlConfigurada'),
            'debug' => Configure::read('debug'),
            'perfil' => Mailer::getConfig('default'),
            'transporte' => TransportFactory::getConfig('default'),
            'idioma' => I18n::getLocale(),
        ];
        $this->enviador = new EnviadorRecuperacaoSenhaSmtp();
        Configure::write('App.fullBaseUrlConfigurada', 'https://senhas.example.com');
        $this->configurarEmail(['className' => TestEmailTransport::class]);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::write('App.fullBaseUrlConfigurada', $this->original['url']);
        Configure::write('debug', $this->original['debug']);
        I18n::setLocale($this->original['idioma']);
        $this->configurarEmail($this->original['transporte'], $this->original['perfil']);
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $transporte
     * @param array<string, mixed> $perfil
     * @return void
     */
    private function configurarEmail(
        array $transporte,
        array $perfil = ['transport' => 'default', 'from' => 'kaw@example.com'],
    ): void {
        TransportFactory::drop('default');
        TransportFactory::setConfig('default', $transporte);
        Mailer::drop('default');
        Mailer::setConfig('default', $perfil);
    }

    /**
     * @return \App\Model\Entity\User
     */
    private function usuario(): User
    {
        return $this->fetchTable(UsersTable::class)->get(1);
    }

    /**
     * @return void
     */
    public function testDisponivelComUrlBaseESmtpConfigurados(): void
    {
        $this->configurarEmail(['className' => SmtpTransport::class, 'host' => 'ssl://smtp.example.com']);
        $this->assertTrue($this->enviador->disponivel());
    }

    /**
     * @param mixed $host
     * @param mixed $remetente
     * @return void
     */
    #[DataProvider('emailIncompleto')]
    public function testIndisponivelSemServidorOuSemRemetente(mixed $host, mixed $remetente): void
    {
        $this->configurarEmail(
            ['className' => SmtpTransport::class, 'host' => $host],
            ['transport' => 'default', 'from' => $remetente],
        );
        $this->assertFalse($this->enviador->disponivel());
        $this->assertFalse($this->enviador->avisarSenhaAlterada($this->usuario()));
    }

    /**
     * @return array<string, array{mixed, mixed}>
     */
    public static function emailIncompleto(): array
    {
        return [
            'sem host' => [null, 'kaw@example.com'],
            'host vazio' => ['', 'kaw@example.com'],
            'sem remetente' => ['ssl://smtp.example.com', null],
            'remetente padrão do config/app.php' => ['ssl://smtp.example.com', 'you@localhost'],
        ];
    }

    /**
     * O link e a senha do SMTP não podem viajar abertos: sem criptografia, só um servidor na própria máquina.
     *
     * @param string $host
     * @param bool $tls
     * @param bool $disponivel
     * @return void
     */
    #[DataProvider('criptografiaDoSmtp')]
    public function testSoEnviaPorSmtpCriptografado(string $host, bool $tls, bool $disponivel): void
    {
        $this->configurarEmail(['className' => SmtpTransport::class, 'host' => $host, 'tls' => $tls]);

        $this->assertSame($disponivel, $this->enviador->disponivel());
        if (!$disponivel) {
            $this->assertFalse($this->enviador->enviarRecuperacao($this->usuario()));
            $this->assertSame(0, $this->fetchTable(RecuperacoesSenhaTable::class)->find()->count());
            $this->assertFalse($this->enviador->avisarSenhaAlterada($this->usuario()));
        }
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function criptografiaDoSmtp(): array
    {
        return [
            'SSL implícito' => ['ssl://smtp.example.com', false, true],
            'TLS implícito' => ['tls://smtp.example.com', false, true],
            'prefixo em maiúsculas' => ['SSL://smtp.example.com', false, true],
            'STARTTLS' => ['smtp.example.com', true, true],
            'sem criptografia' => ['smtp.example.com', false, false],
            'tcp:// sem criptografia' => ['tcp://smtp.example.com', false, false],
            'nome que começa com ssl' => ['ssl.example.com', false, false],
            'própria máquina, pelo nome' => ['localhost', false, true],
            'própria máquina, IPv4' => ['127.0.0.1', false, true],
            'própria máquina, IPv6' => ['[::1]', false, true],
            'nome que imita a própria máquina' => ['localhost.example.com', false, false],
            'IP que imita a própria máquina' => ['127.0.0.1.example.com', false, false],
            'rede interna' => ['10.0.0.5', false, false],
        ];
    }

    /**
     * O motivo vai para o log uma vez por dia, e não a cada abertura do login.
     *
     * @return void
     */
    public function testSmtpSemCriptografiaAvisaNoLogUmaVezPorDia(): void
    {
        Cache::clear();
        Log::setConfig('teste_smtp', ['className' => 'Array', 'levels' => ['warning']]);
        try {
            $this->configurarEmail(['className' => SmtpTransport::class, 'host' => 'smtp.example.com', 'tls' => false]);
            $this->enviador->disponivel();
            $this->enviador->disponivel();
            /** @var \Cake\Log\Engine\ArrayLog $log */
            $log = Log::engine('teste_smtp');
            $avisos = $log->read();
        } finally {
            Log::drop('teste_smtp');
            Cache::clear();
        }

        $this->assertCount(1, $avisos);
        $this->assertStringContainsString('SMTP sem criptografia', $avisos[0]);
    }

    /**
     * Sem um endereço configurado aceitável não há envio, e nenhum token é criado.
     *
     * @param mixed $url
     * @return void
     */
    #[DataProvider('urlsRecusadas')]
    public function testIndisponivelSemUrlBaseAceitavel(mixed $url): void
    {
        Configure::write('debug', false);
        Configure::write('App.fullBaseUrlConfigurada', $url);

        $this->assertFalse($this->enviador->disponivel());
        $this->assertFalse($this->enviador->enviarRecuperacao($this->usuario()));
        $this->assertNoMailSent();
        $this->assertSame(0, $this->getTableLocator()->get('RecuperacoesSenha')->find()->count());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function urlsRecusadas(): array
    {
        return [
            'sem configuração' => [null],
            'http em produção' => ['http://senhas.example.com'],
            'sem esquema' => ['senhas.example.com'],
            'com caminho' => ['https://senhas.example.com/kaw'],
            'com usuário' => ['https://senhas.example.com@outro.example'],
            'com quebra de linha' => ["https://senhas.example.com\n"],
        ];
    }

    /**
     * @return void
     */
    public function testHttpValeSoComODebugLigado(): void
    {
        Configure::write('App.fullBaseUrlConfigurada', 'http://localhost:8080');

        Configure::write('debug', true);
        $this->assertTrue($this->enviador->disponivel());
        Configure::write('debug', false);
        $this->assertFalse($this->enviador->disponivel());
    }

    /**
     * O e-mail vai só para a dona da conta, nas duas versões, com um link que funciona.
     *
     * @return void
     */
    public function testEnviaOLinkDeRecuperacao(): void
    {
        Configure::write('App.fullBaseUrlConfigurada', 'https://senhas.example.com/');

        $this->assertTrue($this->enviador->enviarRecuperacao($this->usuario()));

        $this->assertMailCount(1);
        $this->assertMailSentTo('usuario.fixture@example.com');
        $this->assertMailSentFrom('kaw@example.com');
        $this->assertMailSubjectContains('Recuperação de senha');
        $mensagem = TestEmailTransport::getMessages()[0];
        foreach ([$mensagem->getBodyText(), $mensagem->getBodyHtml()] as $corpo) {
            $this->assertStringContainsString('usuario.fixture', $corpo);
            $this->assertSame(
                1,
                preg_match('#https://senhas\.example\.com/users/redefinir-senha/([0-9a-f]{64})\b#', $corpo, $partes),
            );
            $links = $this->fetchTable(RecuperacoesSenhaTable::class);
            $this->assertSame(1, $links->validarToken($partes[1] ?? '')?->user_id);
        }
    }

    /**
     * @return void
     */
    public function testNaoEnviaParaUmEmailQueJaMudou(): void
    {
        $lido = $this->usuario();
        $this->getTableLocator()->get('Users')->updateAll(['email' => 'novo@example.com'], ['id' => 1]);

        $this->assertFalse($this->enviador->enviarRecuperacao($lido));
        $this->assertNoMailSent();
    }

    /**
     * O nome da pessoa vai escapado no HTML e como está no texto.
     *
     * @return void
     */
    public function testAvisaDaSenhaAlteradaEEscapaONome(): void
    {
        $user = $this->usuario();
        $user->username = 'Silva & Filhos <b>';

        $this->assertTrue($this->enviador->avisarSenhaAlterada($user));

        $this->assertMailSentTo('usuario.fixture@example.com');
        $this->assertMailContainsHtml('Silva &amp; Filhos &lt;b&gt;');
        $this->assertMailContainsText('Silva & Filhos <b>');
        $this->assertMailContainsText('A senha da sua conta no KeyAnyWhere foi alterada');
        $this->assertStringNotContainsString('redefinir-senha', TestEmailTransport::getMessages()[0]->getBodyText());
    }

    /**
     * @return void
     */
    public function testEmailsNoIdiomaDaInstalacao(): void
    {
        I18n::setLocale('es');
        $this->enviador->enviarRecuperacao($this->usuario());
        $this->enviador->avisarSenhaAlterada($this->usuario());

        $this->assertMailSubjectContainsAt(0, 'Recuperación de contraseña');
        $this->assertMailContainsAt(0, 'solo puede usarse una vez');
        $this->assertMailSubjectContainsAt(1, 'fue modificada');
        $this->assertMailContainsAt(1, 'avise al administrador');
    }
}
