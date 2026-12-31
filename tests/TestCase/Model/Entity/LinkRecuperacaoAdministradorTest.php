<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\LinkRecuperacaoAdministrador;
use App\Model\Entity\User;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * @uses \App\Model\Entity\LinkRecuperacaoAdministrador
 */
class LinkRecuperacaoAdministradorTest extends TestCase
{
    /**
     * @param int|null $naGeracao
     * @param int|null $agora
     * @param bool $anulado
     * @return void
     */
    #[DataProvider('passos')]
    public function testAnuladoPeloLogin(?int $naGeracao, ?int $agora, bool $anulado): void
    {
        $link = new LinkRecuperacaoAdministrador();
        $link->tfa_ultimo_passo = $naGeracao;
        $user = new User();
        $user->tfa_ultimo_passo = $agora;

        $this->assertSame($agora, LinkRecuperacaoAdministrador::ultimoPassoDoUsuario($user));
        $this->assertSame($anulado, $link->anuladoPeloLogin($user));
    }

    /**
     * @return array<string, array{int|null, int|null, bool}>
     */
    public static function passos(): array
    {
        return [
            'nunca entrou' => [null, null, false],
            'primeiro login depois do link' => [null, 1, true],
            'nenhum login depois do link' => [59000000, 59000000, false],
            'login no intervalo seguinte' => [59000000, 59000001, true],
            // Quem apagou a coluna não entrou no sistema.
            'coluna apagada' => [59000000, null, false],
        ];
    }

    /**
     * Com o cache do esquema antigo, a busca não traz a coluna: o login do dono ficaria despercebido.
     *
     * @return void
     */
    public function testSemAColunaDoCodigoUsadoNaoLibera(): void
    {
        $user = new User(['username' => 'x']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('falta users.tfa_ultimo_passo');
        (new LinkRecuperacaoAdministrador())->anuladoPeloLogin($user);
    }

    /**
     * @return void
     */
    public function testNadaVemDeFormularioEOHashNaoSai(): void
    {
        $link = new LinkRecuperacaoAdministrador(['permite_nova_senha' => true, 'user_id' => 1], ['guard' => true]);
        $this->assertFalse($link->has('permite_nova_senha'));
        $this->assertFalse($link->has('user_id'));

        $link->token_hash = 'abc';
        $this->assertStringNotContainsString('abc', (string)json_encode($link));
    }
}
