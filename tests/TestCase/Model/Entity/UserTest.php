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
 * Cobre o bypass de 2FA em desenvolvimento, que exige User::VARIAVEL_IGNORA_2FA ligada (ver User::valida2fa()).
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
     * Em desenvolvimento, com a variável ligada explicitamente, valida2fa() aceita qualquer código.
     *
     * @return void
     */
    public function testValida2faAceitaQualquerCodigoEmDesenvolvimentoComAVariavelLigada(): void
    {
        Configure::write('debug', true);
        self::variavelIgnora2fa('true');

        $user = new User();
        $user->tfa_secret = (new Google2FA())->generateSecretKey();

        $this->assertTrue($user->valida2fa('000000'));
    }

    /**
     * REGRESSÃO DE SEGURANÇA: o ambiente de desenvolvimento sozinho (debug ligado + config/.env, o que
     * uma instalação copiada dos exemplos também tem) não desliga o 2FA.
     *
     * @return void
     */
    public function testValida2faRejeitaCodigoIncorretoEmDesenvolvimentoSemAVariavel(): void
    {
        Configure::write('debug', true);

        $user = new User();
        $user->tfa_secret = (new Google2FA())->generateSecretKey();

        foreach ([null, '', 'false', '0'] as $valor) {
            self::variavelIgnora2fa($valor);
            $this->assertFalse($user->valida2fa('000000'), 'Variável: ' . var_export($valor, true));
        }
    }

    /**
     * Fora de desenvolvimento, a variável ligada não desliga o 2FA.
     *
     * @return void
     */
    public function testValida2faIgnoraAVariavelForaDeDesenvolvimento(): void
    {
        Configure::write('debug', false);
        self::variavelIgnora2fa('true');

        $user = new User();
        $user->tfa_secret = (new Google2FA())->generateSecretKey();

        $this->assertFalse($user->valida2fa('000000'));
    }

    /**
     * Fora do ambiente de desenvolvimento, valida2fa() deve validar o código de verdade:
     * aceitar o código correto...
     *
     * @return void
     */
    public function testValida2faAceitaCodigoCorretoForaDeDesenvolvimento(): void
    {
        Configure::write('debug', false);

        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();

        $user = new User();
        $user->tfa_secret = $secret;

        $this->assertTrue($user->valida2fa($google2fa->getCurrentOtp($secret)));
    }

    /**
     * ...e rejeitar um código incorreto.
     *
     * @return void
     */
    public function testValida2faRejeitaCodigoIncorretoForaDeDesenvolvimento(): void
    {
        Configure::write('debug', false);

        $user = new User();
        $user->tfa_secret = (new Google2FA())->generateSecretKey();

        $this->assertFalse($user->valida2fa('000000'));
    }

    /**
     * Com o segredo do 2FA ilegível, nenhum código é aceito (e o login não quebra com um erro 500).
     *
     * @return void
     */
    public function testValida2faComSegredoIlegivelRecusa(): void
    {
        $user = new User(['tfa_secret' => str_repeat('ab', 60)], ['useSetters' => false]);

        $this->assertFalse($user->valida2fa('123456'));
    }
}
