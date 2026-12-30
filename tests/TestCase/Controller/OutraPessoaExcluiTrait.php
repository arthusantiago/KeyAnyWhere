<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Datasource\ConnectionManager;

/**
 * Outra pessoa excluindo um registro ao mesmo tempo que o teste: um segundo processo, com conexão própria.
 */
trait OutraPessoaExcluiTrait
{
    /**
     * Começa a exclusão em outro processo, que só a confirma depois que alguém fica esperando por ela. Retorna
     * com o registro já travado e excluído, mas ainda visível para o teste.
     *
     * @param string $tabela 'categorias' (leva as entradas junto, pela chave estrangeira) ou 'entradas'.
     * @param int $id
     * @return \Closure(): void Espera o processo terminar e confere que alguém esperou por ele.
     */
    private function outraPessoaExclui(string $tabela, int $id): callable
    {
        $codigo = <<<'PHP'
            $banco = new PDO(getenv('KAW_DSN'), getenv('KAW_USUARIO'), getenv('KAW_SENHA'));
            $banco->beginTransaction();
            $banco->exec(sprintf('DELETE FROM %s WHERE id = %d', $argv[1], $argv[2]));
            echo "excluiu\n";
            $esperando = 'SELECT count(*) FROM pg_stat_activity WHERE pg_backend_pid() = ANY(pg_blocking_pids(pid))';
            $prazo = microtime(true) + 10;
            do {
                usleep(10000);
                $banco->query('SELECT pg_stat_clear_snapshot()')->fetchColumn();
                $alguem = $banco->query($esperando)->fetchColumn() > 0;
            } while (!$alguem && microtime(true) < $prazo);
            $banco->commit();
            exit($alguem ? 0 : 1);
            PHP;
        $config = ConnectionManager::get('test')->config();
        $processo = proc_open(
            [PHP_BINARY, '-r', $codigo, '--', $tabela, (string)$id],
            [1 => ['pipe', 'w']],
            $saida,
            null,
            [
                'KAW_DSN' => sprintf(
                    'pgsql:host=%s;port=%s;dbname=%s',
                    $config['host'],
                    $config['port'] ?? 5432,
                    $config['database'],
                ),
                'KAW_USUARIO' => $config['username'],
                'KAW_SENHA' => $config['password'],
            ] + getenv(),
        );
        $this->assertIsResource($processo);
        $this->assertSame("excluiu\n", fgets($saida[1]));

        return function () use ($processo, $saida): void {
            fclose($saida[1]);
            $this->assertSame(0, proc_close($processo), 'Ninguém esperou pela exclusão do outro processo.');
        };
    }
}
