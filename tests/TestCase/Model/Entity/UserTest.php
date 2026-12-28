<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\User;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use PragmaRX\Google2FA\Google2FA;

/**
 * App\Model\Entity\User Test Case
 *
 * Cobre o bypass de 2FA em desenvolvimento, que exige User::VARIAVEL_IGNORA_2FA ligada (ver User::ignoraVerificacao2fa()).
 */
class UserTest extends TestCase
{
    /**
     * tearDown method
     *
     * @return void
     */
    public function tearDown(): void
    {
        // Restaura o valor usado pelo restante da suíte (config/.env local define DEBUG=true).
        Configure::write('debug', true);
        self::variavelIgnora2fa(null);

        parent::tearDown();
    }

    /**
     * Liga (ou desliga, com nulo) a variável que desativa a verificação do 2FA em desenvolvimento.
     *
     * @param string|null $valor
     * @return void
     */
    private static function variavelIgnora2fa(?string $valor): void
    {
        unset($_SERVER[User::VARIAVEL_IGNORA_2FA], $_ENV[User::VARIAVEL_IGNORA_2FA]);
        putenv($valor === null ? User::VARIAVEL_IGNORA_2FA : User::VARIAVEL_IGNORA_2FA . '=' . $valor);
    }

    /**
     * Em desenvolvimento, com a variável ligada explicitamente, o código não é conferido.
     *
     * @return void
     */
    public function testIgnoraVerificacao2faEmDesenvolvimentoComAVariavelLigada(): void
    {
        Configure::write('debug', true);
        self::variavelIgnora2fa('true');

        $this->assertTrue(User::ignoraVerificacao2fa());
    }

    /**
     * REGRESSÃO DE SEGURANÇA: o ambiente de desenvolvimento sozinho (debug ligado + config/.env, o que
     * uma instalação copiada dos exemplos também tem) não desliga o 2FA.
     *
     * @return void
     */
    public function testConfereO2faEmDesenvolvimentoSemAVariavel(): void
    {
        Configure::write('debug', true);

        foreach ([null, '', 'false', '0'] as $valor) {
            self::variavelIgnora2fa($valor);
            $this->assertFalse(User::ignoraVerificacao2fa(), 'Variável: ' . var_export($valor, true));
        }
    }

    /**
     * Fora de desenvolvimento, a variável ligada não desliga o 2FA.
     *
     * @return void
     */
    public function testConfereO2faForaDeDesenvolvimentoMesmoComAVariavel(): void
    {
        Configure::write('debug', false);
        self::variavelIgnora2fa('true');

        $this->assertFalse(User::ignoraVerificacao2fa());
    }

    /**
     * O passo do código certo; e nulo para o mesmo código depois de aceito, ou para um errado.
     *
     * @return void
     */
    public function testPassoDoCodigo2fa(): void
    {
        $google2fa = new Google2FA();
        $user = new User();
        $user->tfa_secret = $google2fa->generateSecretKey();
        $passo = $google2fa->getTimestamp();
        $codigo = $google2fa->oathTotp($user->descripSecret2FA(), $passo);

        foreach ([null, $passo - 1] as $ultimo) {
            $user->tfa_ultimo_passo = $ultimo;
            $this->assertSame($passo, $user->passoDoCodigo2fa($codigo));
        }

        $user->tfa_ultimo_passo = $passo;
        $this->assertNull($user->passoDoCodigo2fa($codigo));
        $this->assertNull($user->passoDoCodigo2fa('abcdef'));
    }

    /**
     * Com o segredo do 2FA ilegível, nenhum código é aceito (e o login não quebra com um erro 500).
     *
     * @return void
     */
    public function testPassoDoCodigo2faComSegredoIlegivelRecusa(): void
    {
        $user = new User(['tfa_secret' => str_repeat('ab', 60)], ['useSetters' => false]);

        $this->assertNull($user->passoDoCodigo2fa('123456'));
    }
}
