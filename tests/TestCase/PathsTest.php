<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * As pastas de config/paths.php, com e sem as variáveis de ambiente. Num processo à parte, porque as
 * constantes já estão definidas no do teste.
 */
class PathsTest extends TestCase
{
    /**
     * @param array<string, string> $ambiente
     * @param array<string, string> $esperado
     */
    #[DataProvider('ambientes')]
    public function testPastas(array $ambiente, array $esperado): void
    {
        $codigo = 'require $argv[1]; echo json_encode(["TMP" => TMP, "LOGS" => LOGS, "CACHE" => CACHE]);';
        $processo = proc_open(
            [PHP_BINARY, '-r', $codigo, dirname(__DIR__, 2) . '/config/paths.php'],
            [1 => ['pipe', 'w']],
            $pipes,
            null,
            $ambiente,
        );
        $this->assertIsResource($processo);
        $saida = (string)stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        $this->assertSame(0, proc_close($processo));
        $this->assertSame($esperado, json_decode($saida, true));
    }

    /**
     * @return array<string, array{array<string, string>, array<string, string>}>
     */
    public static function ambientes(): array
    {
        $raiz = dirname(__DIR__, 2);

        return [
            'sem variáveis' => [
                [],
                ['TMP' => $raiz . '/tmp/', 'LOGS' => $raiz . '/logs/', 'CACHE' => $raiz . '/tmp/cache/'],
            ],
            'pastas próprias' => [
                ['APP_TMP_DIR' => '/var/cache/x', 'APP_LOGS_DIR' => '/var/log/x/'],
                ['TMP' => '/var/cache/x/', 'LOGS' => '/var/log/x/', 'CACHE' => '/var/cache/x/cache/'],
            ],
        ];
    }
}
