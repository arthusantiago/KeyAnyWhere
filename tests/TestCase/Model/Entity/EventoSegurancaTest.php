<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Log\Seguranca;
use App\Model\Entity\EventoSeguranca;
use App\Model\Entity\User;
use Cake\TestSuite\TestCase;
use ReflectionClass;

/**
 * @uses \App\Model\Entity\EventoSeguranca
 */
class EventoSegurancaTest extends TestCase
{
    /**
     * @return void
     */
    public function testDescricaoUsuarioComUsuarioCarregado(): void
    {
        $evento = new EventoSeguranca(['usuario_id' => 1, 'user' => new User(['id' => 1, 'username' => 'fulano'])]);

        $this->assertSame('fulano', $evento->descricaoUsuario());
    }

    /**
     * Login com um e-mail que não pertence a nenhuma conta.
     *
     * @return void
     */
    public function testDescricaoUsuarioSemConta(): void
    {
        $evento = new EventoSeguranca(['usuario_id' => null, 'user' => null]);

        $this->assertSame('—', $evento->descricaoUsuario());
    }

    /**
     * @return void
     */
    public function testDescricaoUsuarioExcluido(): void
    {
        $evento = new EventoSeguranca(['usuario_id' => 7, 'user' => null]);

        $this->assertSame('Usuário excluído (#7)', $evento->descricaoUsuario());
    }

    /**
     * Um evento sem rótulo apareceria na tela com o nome interno.
     *
     * @return void
     */
    public function testTituloDosEventos(): void
    {
        $titulos = [
            Seguranca::LOGIN_BLOQUEADO => 'Login bloqueado por excesso de tentativas',
            Seguranca::LOGIN_2FA_BLOQUEADO => 'Segundo fator bloqueado por excesso de códigos errados',
            Seguranca::RECUPERACAO_SENHA_PEDIDA => 'Pedido de recuperação de senha',
            Seguranca::RECUPERACAO_SENHA_LIMITE => 'Excesso de pedidos de recuperação de senha',
            Seguranca::SENHA_REDEFINIDA => 'Senha alterada pela recuperação de senha',
            Seguranca::RECUPERACAO_ADMINISTRADOR_LINK => 'Link para recuperar o acesso de um administrador',
            Seguranca::ADMINISTRADOR_RECUPERADO => 'Acesso de administrador recuperado com um segundo fator novo',
        ];
        foreach ($titulos as $evento => $titulo) {
            $this->assertSame($titulo, (new EventoSeguranca(['evento' => $evento]))->titulo());
        }
    }

    /**
     * Todo evento de App\Log\Seguranca tem um rótulo.
     *
     * @return void
     */
    public function testTodoEventoTemTitulo(): void
    {
        $eventos = (new ReflectionClass(Seguranca::class))->getConstants();
        unset($eventos['ESCOPO']);

        $this->assertNotEmpty($eventos);
        foreach ($eventos as $evento) {
            $this->assertNotSame($evento, (new EventoSeguranca(['evento' => $evento]))->titulo());
        }
    }
}
