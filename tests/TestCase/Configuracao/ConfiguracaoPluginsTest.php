<?php
declare(strict_types=1);

namespace App\Test\TestCase\Configuracao;

use App\Configuracao\ConfiguracaoPlugins;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;

/**
 * O config/app.php de um plugin local é mesclado por cima do config/app.php do core.
 */
class ConfiguracaoPluginsTest extends TestCase
{
    private string $pasta;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        // Pasta única por processo (a mutação roda vários em paralelo).
        $this->pasta = sys_get_temp_dir() . DS . 'configuracao_plugins_' . bin2hex(random_bytes(6)) . DS;
        mkdir($this->pasta, 0777, true);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $this->apagar($this->pasta);
        Configure::delete('TesteConfigPlugin');
        parent::tearDown();
    }

    /**
     * @return void
     */
    public function testMesclaOAppDoPluginPorCimaDoCore(): void
    {
        Configure::write('TesteConfigPlugin', [
            'mantido' => 'core',
            'trocado' => 'core',
            'lista' => ['a', 'b', 'c'],
        ]);
        $this->criarApp('MeuPlugin', "['TesteConfigPlugin' => ['trocado' => 'plugin', 'novo' => 1, 'lista' => ['x']]]");

        $carregados = ConfiguracaoPlugins::carregar(['MeuPlugin' => []], $this->pasta);

        $this->assertSame(['MeuPlugin'], $carregados);
        $this->assertSame('core', Configure::read('TesteConfigPlugin.mantido'));
        $this->assertSame('plugin', Configure::read('TesteConfigPlugin.trocado'));
        $this->assertSame(1, Configure::read('TesteConfigPlugin.novo'));
        // Lista numérica: o Hash::merge acrescenta os itens do plugin aos do core (como no app_local.php).
        $this->assertSame(['a', 'b', 'c', 'x'], Configure::read('TesteConfigPlugin.lista'));
        // O engine temporário não fica registrado.
        $this->assertFalse(Configure::isConfigured('kaw_plugin_app'));
    }

    /**
     * @return void
     */
    public function testCarregaNaOrdemDaListaEAceitaOsDoisFormatos(): void
    {
        $this->criarApp('Primeiro', "['TesteConfigPlugin' => ['valor' => 'primeiro']]");
        $this->criarApp('Vendor/Segundo', "['TesteConfigPlugin' => ['valor' => 'segundo']]");

        $carregados = ConfiguracaoPlugins::carregar(['Primeiro', 'Vendor/Segundo' => []], $this->pasta);

        $this->assertSame(['Primeiro', 'Vendor/Segundo'], $carregados);
        $this->assertSame('segundo', Configure::read('TesteConfigPlugin.valor'));
    }

    /**
     * @return void
     */
    public function testIgnoraPluginSemAppPhpEEntradaInvalida(): void
    {
        mkdir($this->pasta . 'SemConfig' . DS . 'config', 0777, true);
        Configure::write('TesteConfigPlugin.valor', 'core');

        $carregados = ConfiguracaoPlugins::carregar(
            ['SemConfig' => [], 'Inexistente' => [], 0 => '', 1 => ['opcao' => true]],
            rtrim($this->pasta, DS),
        );

        $this->assertSame([], $carregados);
        $this->assertSame('core', Configure::read('TesteConfigPlugin.valor'));
    }

    /**
     * @return void
     */
    public function testPastasDeConfiguracaoMontaOCaminhoDoPlugin(): void
    {
        $this->criarApp('MeuPlugin', '[]');

        $this->assertSame(
            ['MeuPlugin' => $this->pasta . 'MeuPlugin' . DS . 'config' . DS],
            ConfiguracaoPlugins::pastasDeConfiguracao(['MeuPlugin' => []], rtrim($this->pasta, DS)),
        );
    }

    /**
     * @param string $plugin
     * @param string $retorno O array PHP devolvido pelo app.php.
     * @return void
     */
    private function criarApp(string $plugin, string $retorno): void
    {
        $config = $this->pasta . str_replace('/', DS, $plugin) . DS . 'config' . DS;
        mkdir($config, 0777, true);
        file_put_contents($config . 'app.php', "<?php\nreturn {$retorno};\n");
    }

    /**
     * @param string $caminho
     * @return void
     */
    private function apagar(string $caminho): void
    {
        if (is_dir($caminho)) {
            foreach (array_diff((array)scandir($caminho), ['.', '..']) as $item) {
                $this->apagar(rtrim($caminho, DS) . DS . $item);
            }
            rmdir($caminho);
        } elseif (is_file($caminho)) {
            unlink($caminho);
        }
    }
}
