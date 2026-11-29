<?php
declare(strict_types=1);

namespace App\Configuracao;

use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;

/**
 * Carrega o `config/app.php` dos plugins locais (`plugins/<Plugin>/config/app.php`) por cima do
 * `config/app.php` do core.
 *
 * Roda no config/bootstrap.php depois do `config/app.php` e antes do `config/app_local.php`, ou seja,
 * antes de o bootstrap consumir `Cache`, `Datasources`, `Log`, `Error`, `Security`... — o `bootstrap()`
 * de um plugin roda tarde demais para mudar essas chaves. A ordem fica: core → plugins → instalação
 * (`app_local.php`, que continua com a palavra final).
 *
 * Os valores são mesclados como os do `app_local.php` (`Hash::merge`, recursivo): o plugin só precisa
 * declarar as chaves que muda. Atenção: uma lista numérica (ex.: `levels` de um log) não é trocada, os
 * itens do plugin são acrescentados aos do core; para mudar a lista, use outra chave (outro engine).
 */
class ConfiguracaoPlugins
{
    /**
     * Nome do engine temporário do Configure usado na carga de cada plugin.
     */
    private const ENGINE = 'kaw_plugin_app';

    /**
     * @param array<array-key, mixed> $plugins A lista do `config/plugins.php` (`Nome => [opções]` ou `[Nome, ...]`).
     * @param string $pastaPlugins A pasta dos plugins locais (`ROOT/plugins/`).
     * @return list<string> Os plugins cujo `config/app.php` foi carregado, na ordem.
     */
    public static function carregar(array $plugins, string $pastaPlugins): array
    {
        $carregados = [];
        foreach (self::pastasDeConfiguracao($plugins, $pastaPlugins) as $plugin => $pasta) {
            Configure::config(self::ENGINE, new PhpConfig($pasta));
            try {
                Configure::load('app', self::ENGINE);
            } finally {
                Configure::drop(self::ENGINE);
            }
            $carregados[] = $plugin;
        }

        return $carregados;
    }

    /**
     * As pastas `config/` dos plugins que têm um `app.php`, indexadas pelo nome do plugin.
     *
     * @param array<array-key, mixed> $plugins
     * @param string $pastaPlugins
     * @return array<string, string>
     */
    public static function pastasDeConfiguracao(array $plugins, string $pastaPlugins): array
    {
        $pastas = [];
        foreach ($plugins as $chave => $valor) {
            $plugin = is_int($chave) ? $valor : $chave;
            if (!is_string($plugin) || $plugin === '') {
                continue;
            }
            $pasta = rtrim($pastaPlugins, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $plugin) . DIRECTORY_SEPARATOR
                . 'config' . DIRECTORY_SEPARATOR;
            if (is_file($pasta . 'app.php')) {
                $pastas[$plugin] = $pasta;
            }
        }

        return $pastas;
    }
}
