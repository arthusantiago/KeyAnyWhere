<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Application;
use App\Command\RecuperarAdministradorCommand;
use App\Command\TrocarChaveCommand;
use App\Model\Table\LinksRecuperacaoAdministradorTable;
use App\Test\TestCase\Service\RecuperacaoAdministradorTrait;
use Cake\Console\CommandCollection;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @uses \App\Command\RecuperarAdministradorCommand
 */
class RecuperarAdministradorCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;
    use RecuperacaoAdministradorTrait;

    private const URL = 'https://senhas.example.com';

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.Sessions',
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
        Configure::write('App.fullBaseUrlConfigurada', null);
        $this->prepararAdministrador();
    }

    /**
     * @return string O token do link mostrado.
     */
    private function tokenMostrado(): string
    {
        $link = '#^Link: ' . preg_quote(self::URL, '#') . '/users/recuperar-administrador/([0-9a-f]{64})$#m';
        $saida = implode("\n", $this->_out?->messages() ?? []);
        if (preg_match($link, $saida, $partes) !== 1) {
            $this->fail($saida);
        }

        return $partes[1];
    }

    /**
     * @param string $comando
     * @param string $mensagem
     * @return void
     */
    private function assertRecusado(string $comando, string $mensagem): void
    {
        $this->exec($comando);

        $this->assertExitError();
        $this->assertErrorContains($mensagem);
        $this->assertErrorContains('Nada foi alterado.');
        $this->assertOutputNotContains('Link:');
        $this->assertNull($this->linkGravado());
        $this->assertSame(self::EMAIL, $this->administrador()->email);
    }

    /**
     * @return void
     */
    public function testGeraOLink(): void
    {
        $agora = new DateTime('2026-12-29 10:00:00', 'America/Sao_Paulo');
        $fuso = date_default_timezone_get();
        DateTime::setTestNow($agora);
        date_default_timezone_set('America/Sao_Paulo');
        try {
            $this->exec('recuperar_administrador --url ' . self::URL . '/');
        } finally {
            date_default_timezone_set($fuso);
        }

        $this->assertExitSuccess();
        $this->assertOutputContains('Administrador: ' . self::EMAIL);
        $this->assertOutputContains('Vale até 29/12/2026 11:00 (America/Sao_Paulo), uma vez.');
        $this->assertOutputContains('O link pede a senha atual.');
        $link = $this->links()->validarHash(LinksRecuperacaoAdministradorTable::hash($this->tokenMostrado()));
        $this->assertFalse($link?->permite_nova_senha);
    }

    /**
     * @return void
     */
    public function testNovaSenhaEEmailNovo(): void
    {
        $this->exec('recuperar_administrador ' . self::EMAIL
            . ' --nova-senha --email-novo novo@example.com --url ' . self::URL);

        $this->assertExitSuccess();
        $this->assertOutputContains('Administrador: novo@example.com');
        $this->assertOutputContains('entregue-o só ao administrador');
        $link = $this->links()->validarHash(LinksRecuperacaoAdministradorTable::hash($this->tokenMostrado()));
        $this->assertTrue($link?->permite_nova_senha);
        $this->assertSame('novo@example.com', $link->user->email);
    }

    /**
     * @return void
     */
    public function testEnderecoDaConfiguracao(): void
    {
        Configure::write('App.fullBaseUrlConfigurada', self::URL);

        $this->exec('recuperar_administrador');

        $this->assertExitSuccess();
        $this->tokenMostrado();
    }

    /**
     * @param string $argumentos
     * @param string $mensagem
     * @return void
     */
    #[DataProvider('recusas')]
    public function testRecusas(string $argumentos, string $mensagem): void
    {
        Configure::write('debug', false);
        $this->criarUsuario();

        $this->assertRecusado(trim('recuperar_administrador ' . $argumentos), $mensagem);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function recusas(): array
    {
        $url = ' --url ' . self::URL;

        return [
            'sem endereço' => ['', 'Informe o endereço da instalação em --url'],
            'sem endereço, com e-mail novo' => ['--email-novo novo@example.com', 'Informe o endereço'],
            'endereço http' => ['--url http://senhas.example.com', 'O endereço de --url precisa ser'],
            'usuário comum' => ['comum@example.com' . $url, 'Esse usuário não é administrador'],
            'ninguém' => ['ninguem@example.com' . $url, 'Não há um usuário com esse e-mail'],
            'e-mail novo inválido' => ['--email-novo x' . $url, 'O e-mail novo não é válido'],
            'e-mail novo vazio' => ['--email-novo ""' . $url, 'O e-mail novo não é válido'],
            'cancelar com e-mail novo' => ['--cancelar --email-novo novo@example.com', 'Use --cancelar sem'],
            'cancelar com nova senha' => ['--cancelar --nova-senha', 'Use --cancelar sem'],
        ];
    }

    /**
     * @return void
     */
    public function testMaisDeUmAdministrador(): void
    {
        $this->criarUsuario('outro@example.com', root: true);

        $this->assertRecusado('recuperar_administrador --url ' . self::URL, 'Há mais de um administrador');
        $this->assertRecusado('recuperar_administrador --cancelar', 'Há mais de um administrador');

        $this->exec('recuperar_administrador outro@example.com --url ' . self::URL);
        $this->assertExitSuccess();
        $this->assertOutputContains('Administrador: outro@example.com');
    }

    /**
     * @return void
     */
    public function testCancelar(): void
    {
        $this->gerarToken();

        $this->exec('recuperar_administrador --cancelar');
        $this->assertExitSuccess();
        $this->assertOutputContains('Link cancelado.');
        $this->assertNull($this->linkGravado());

        $this->exec('recuperar_administrador --cancelar');
        $this->assertExitSuccess();
        $this->assertOutputContains('Não havia um link em aberto.');
    }

    /**
     * Um plugin troca o comando pelo dele no `console()`, que roda depois do da aplicação: não sobra outro nome
     * que chame o do core.
     *
     * @return void
     */
    public function testUmPluginTrocaOComando(): void
    {
        $app = new Application(dirname(__DIR__, 3) . '/config');
        $this->assertSame(['recuperar_administrador'], $this->nomesDoComando($app));

        $app->addPlugin(new class (['name' => 'Outro']) extends BasePlugin {
            /**
             * @param \Cake\Console\CommandCollection $commands
             * @return \Cake\Console\CommandCollection
             */
            public function console(CommandCollection $commands): CommandCollection
            {
                return $commands->add('recuperar_administrador', TrocarChaveCommand::class);
            }
        });

        $this->assertSame([], $this->nomesDoComando($app));
        $this->assertSame(TrocarChaveCommand::class, $this->comandos($app)->get('recuperar_administrador'));
    }

    /**
     * @param \App\Application $app
     * @return \Cake\Console\CommandCollection Na ordem do CommandRunner.
     */
    private function comandos(Application $app): CommandCollection
    {
        return $app->pluginConsole($app->console(new CommandCollection()));
    }

    /**
     * @param \App\Application $app
     * @return list<string> Os nomes que chamam o comando do core.
     */
    private function nomesDoComando(Application $app): array
    {
        $nomes = [];
        foreach ($this->comandos($app) as $nome => $classe) {
            if (is_a($classe, RecuperarAdministradorCommand::class, true)) {
                $nomes[] = $nome;
            }
        }

        return $nomes;
    }

    /**
     * A ajuda, o resultado e a recusa saem no idioma da instalação.
     *
     * @return void
     */
    public function testEmEspanhol(): void
    {
        $idioma = I18n::getLocale();
        I18n::setLocale('es');
        try {
            $this->exec('recuperar_administrador --help');
            $this->assertOutputContains('Genera un enlace');

            $this->exec('recuperar_administrador --cancelar');
            $this->assertExitSuccess();
            $this->assertOutputContains('No había un enlace vigente.');

            $this->exec('recuperar_administrador naoexiste@example.com --url ' . self::URL);
            $this->assertExitError();
            $this->assertErrorContains('No hay un usuario con ese correo electrónico.');
            $this->assertErrorContains('No se modificó nada.');

            $this->exec('recuperar_administrador --url ' . self::URL);
            $this->assertExitSuccess();
            $this->assertOutputContains('Enlace: ' . self::URL . '/users/recuperar-administrador/');
            $this->assertOutputContains('Vale hasta ');
        } finally {
            I18n::setLocale($idioma);
        }
    }
}
