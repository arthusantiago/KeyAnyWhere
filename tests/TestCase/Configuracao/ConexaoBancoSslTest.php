<?php
declare(strict_types=1);

namespace App\Test\TestCase\Configuracao;

use Cake\Database\Connection;
use Cake\Database\Driver\Postgres;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * SSL da conexão `default` (config/app.php).
 *
 * Até a 2.4.0 o `sslmode` ficava dentro de `flags`, onde o driver do CakePHP o ignora: valia o padrão
 * do libpq (`prefer`) e, com um servidor sem SSL, a conexão seguia sem criptografia.
 */
class ConexaoBancoSslTest extends TestCase
{
    /**
     * A conexão `default` exige SSL do jeito que o driver Postgres lê (`ssl` + `ssl_mode`).
     *
     * @return void
     */
    public function testConexaoDefaultExigeSsl(): void
    {
        $config = ConnectionManager::getConfig('default');

        $this->assertIsArray($config);
        $this->assertTrue($config['ssl']);
        $this->assertSame('require', $config['ssl_mode']);
        $this->assertArrayNotHasKey('sslmode', $config['flags'] ?? []);
    }

    /**
     * O `ssl_mode` chega ao servidor: com `disable`, a sessão aberta no PostgreSQL não usa SSL.
     *
     * Usa `disable` porque o PostgreSQL do CI não tem SSL; o que se prova é que a chave chega ao libpq
     * (dentro de `flags`, ela não chegava).
     *
     * @return void
     */
    public function testSslModeChegaAoServidor(): void
    {
        $config = ConnectionManager::getConfig('test');
        $this->assertIsArray($config);
        $config = ['driver' => Postgres::class, 'ssl' => true, 'ssl_mode' => 'disable'] + $config;
        unset($config['className']);
        $conexao = new Connection($config);

        try {
            $ssl = $conexao
                ->execute('SELECT ssl FROM pg_stat_ssl WHERE pid = pg_backend_pid()')
                ->fetchColumn(0);
        } finally {
            $conexao->getDriver()->disconnect();
        }

        $this->assertFalse((bool)$ssl);
    }
}
