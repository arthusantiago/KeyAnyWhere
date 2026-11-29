<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Model\Entity\User;
use Cake\TestSuite\TestCase;

/**
 * Os arquivos de exemplo (copiados numa instalação nova) não trazem segredos nem deixam a instalação em
 * modo de desenvolvimento por padrão.
 */
class ArquivosDeExemploTest extends TestCase
{
    private const CONFIG = __DIR__ . '/../../config/';

    /**
     * @return array<string, string>
     */
    private static function variaveisDoEnvExample(): array
    {
        $conteudo = (string)file_get_contents(self::CONFIG . '.env.example');
        preg_match_all('/^export ([A-Z0-9_]+)="(.*)"$/m', $conteudo, $encontradas, PREG_SET_ORDER);

        $variaveis = [];
        foreach ($encontradas as [, $nome, $valor]) {
            $variaveis[$nome] = $valor;
        }

        return $variaveis;
    }

    /**
     * @return void
     */
    public function testEnvExampleNaoTrazSegredos(): void
    {
        $variaveis = self::variaveisDoEnvExample();

        foreach (['SECURITY_SALT', 'KEY_CRIPTOGRAFIC', 'CONFIG_INICIAL_TOKEN', 'DB_DEFAULT_PASSWORD', 'DB_TEST_PASSWORD'] as $nome) {
            $this->assertArrayHasKey($nome, $variaveis);
            $this->assertSame('', $variaveis[$nome], "{$nome} precisa vir vazio no config/.env.example.");
        }
    }

    /**
     * A variável que desliga o 2FA em desenvolvimento nunca vem ligada num arquivo de exemplo.
     *
     * @return void
     */
    public function testEnvExampleNaoDesligaO2fa(): void
    {
        $this->assertStringNotContainsString(
            User::VARIAVEL_IGNORA_2FA,
            (string)file_get_contents(self::CONFIG . '.env.example'),
        );
    }

    /**
     * Sem DEBUG no ambiente, os dois exemplos de configuração deixam o debug desligado.
     *
     * @return void
     */
    public function testExemplosDeConfiguracaoSemDebugPorPadrao(): void
    {
        $anterior = [$_SERVER['DEBUG'] ?? null, $_ENV['DEBUG'] ?? null, getenv('DEBUG')];
        unset($_SERVER['DEBUG'], $_ENV['DEBUG']);
        putenv('DEBUG');

        try {
            $this->assertFalse((include self::CONFIG . 'app_local.example.php')['debug']);
            $this->assertFalse((include self::CONFIG . 'app.example.php')['debug']);
        } finally {
            if ($anterior[0] !== null) {
                $_SERVER['DEBUG'] = $anterior[0];
            }
            if ($anterior[1] !== null) {
                $_ENV['DEBUG'] = $anterior[1];
            }
            if ($anterior[2] !== false) {
                putenv('DEBUG=' . $anterior[2]);
            }
        }
    }
}
