<?php
declare(strict_types=1);

namespace App\Test\TestCase\Console;

use App\Console\MigrateSemDumpCommand;
use Cake\Console\Arguments;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;

/**
 * App\Console\MigrateSemDumpCommand: `migrations migrate` sem gravar o dump do schema.
 */
class MigrateSemDumpCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * Liga o `no-lock` e mantém as outras opções.
     *
     * @return void
     */
    public function testSemDumpLigaNoLockEMantemAsOutrasOpcoes(): void
    {
        $args = new Arguments([], ['connection' => 'test', 'no-lock' => false, 'dry-run' => false], []);

        $semDump = MigrateSemDumpCommand::semDump($args);

        $this->assertTrue($semDump->getOption('no-lock'));
        $this->assertSame('test', $semDump->getOption('connection'));
        $this->assertFalse($semDump->getOption('dry-run'));
        $this->assertSame([], $semDump->getArguments());
    }

    /**
     * Em produção, migrar não regrava o `config/Migrations/schema-dump-test.lock` (a pasta do código é
     * somente leitura para o `www-data`, e o comando terminava com erro).
     *
     * @return void
     */
    public function testMigrateEmProducaoNaoGravaODump(): void
    {
        Configure::write('debug', false);
        $dump = dirname(__DIR__, 3) . '/config/Migrations/schema-dump-test.lock';
        $antes = file_exists($dump) ? (string)file_get_contents($dump) : null;
        if ($antes !== null) {
            file_put_contents($dump, $antes . ' ');
        }

        try {
            $this->exec('migrations migrate --connection test');

            $this->assertExitSuccess();
            $this->assertOutputNotContains('Dumping');
            $this->assertSame($antes === null ? null : $antes . ' ', file_exists($dump) ? file_get_contents($dump) : null);
        } finally {
            if ($antes === null && file_exists($dump)) {
                unlink($dump);
            } elseif ($antes !== null) {
                file_put_contents($dump, $antes);
            }
        }
    }
}
