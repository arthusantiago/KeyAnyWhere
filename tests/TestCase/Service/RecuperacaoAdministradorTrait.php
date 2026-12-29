<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Entity\LinkRecuperacaoAdministrador;
use App\Model\Entity\User;
use App\Model\Table\LinksRecuperacaoAdministradorTable;
use App\Model\Table\UsersTable;
use App\Service\RecuperacaoAdministrador;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use PHPUnit\Framework\Attributes\After;
use PragmaRX\Google2FA\Google2FA;

/**
 * O administrador da fixture (id 1), com uma senha e um segredo do 2FA conhecidos, e o link dele.
 */
trait RecuperacaoAdministradorTrait
{
    use LocatorAwareTrait;

    protected const EMAIL = 'usuario.fixture@example.com';

    protected string $senha;

    /**
     * Outra senha, dentro das regras.
     */
    protected string $senhaNova;

    protected string $segredoAntigo;

    /**
     * @return void
     */
    protected function prepararAdministrador(): void
    {
        $this->senha = 'Aa1!' . bin2hex(random_bytes(8));
        $this->senhaNova = 'Bb2!' . bin2hex(random_bytes(8));
        $this->segredoAntigo = (new Google2FA())->generateSecretKey();
        $administrador = $this->administrador();
        $administrador->password = $this->senha;
        $administrador->tfa_secret = $this->segredoAntigo;
        $this->users()->saveOrFail($administrador, ['auditoria_acao' => false]);
    }

    /**
     * @return void
     */
    #[After]
    protected function voltarORelogio(): void
    {
        DateTime::setTestNow(null);
    }

    /**
     * @param bool $permiteNovaSenha
     * @param string|null $emailNovo
     * @return string O token de um link novo do administrador.
     */
    protected function gerarToken(bool $permiteNovaSenha = false, ?string $emailNovo = null): string
    {
        return (new RecuperacaoAdministrador())
            ->gerarLink($this->administrador(), $emailNovo, $permiteNovaSenha)
            ->token;
    }

    /**
     * @return void
     */
    protected function entrarComOCelular(): void
    {
        $this->users()->updateAll(['tfa_ultimo_passo' => (new Google2FA())->getTimestamp()], ['id' => 1]);
    }

    /**
     * @return \App\Model\Entity\User
     */
    protected function administrador(): User
    {
        return $this->users()->get(1);
    }

    /**
     * @return \App\Model\Entity\LinkRecuperacaoAdministrador|null O link do administrador, valendo ou não.
     */
    protected function linkGravado(): ?LinkRecuperacaoAdministrador
    {
        $link = $this->links()->find()->where(['user_id' => 1])->first();
        $this->assertTrue($link === null || $link instanceof LinkRecuperacaoAdministrador);

        return $link;
    }

    /**
     * @param string $email
     * @param bool $root
     * @return \App\Model\Entity\User
     */
    protected function criarUsuario(string $email = 'comum@example.com', bool $root = false): User
    {
        $user = $this->users()->newEntity([
            'username' => strstr($email, '@', true),
            'email' => $email,
            'password' => 'Aa1!' . bin2hex(random_bytes(8)),
        ]);
        $user->root = $root;
        $user->tfa_ativo = true;
        $user->tfa_secret = (new Google2FA())->generateSecretKey();

        return $this->users()->saveOrFail($user, ['auditoria_acao' => false]);
    }

    /**
     * @return \App\Model\Table\UsersTable
     */
    protected function users(): UsersTable
    {
        return $this->fetchTable(UsersTable::class);
    }

    /**
     * @return \App\Model\Table\LinksRecuperacaoAdministradorTable
     */
    protected function links(): LinksRecuperacaoAdministradorTable
    {
        return $this->fetchTable(LinksRecuperacaoAdministradorTable::class);
    }
}
