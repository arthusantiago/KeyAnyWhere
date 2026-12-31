<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Auditoria\AuditavelTrait;
use App\Model\Entity\LinkRecuperacaoAdministrador;
use App\Model\Entity\User;
use Cake\I18n\DateTime;
use Cake\ORM\Table;

/**
 * O link em aberto que devolve o acesso a um administrador, um por usuário (índice único). Um registro existe
 * só enquanto o link pode ser usado: usar, cancelar ou trocar por outro é apagar.
 *
 * Quem grava aqui já travou a linha do usuário (`FOR UPDATE`), e tudo roda na transação de quem chama. As
 * regras estão em Service\RecuperacaoAdministrador e Service\RecuperacaoAdministradorLink.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\UsersTable> $Users
 * @method \App\Model\Entity\LinkRecuperacaoAdministrador newEmptyEntity()
 * @method \App\Model\Entity\LinkRecuperacaoAdministrador saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @extends \Cake\ORM\Table<array{}>
 */
class LinksRecuperacaoAdministradorTable extends Table
{
    use AuditavelTrait;

    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('links_recuperacao_administrador');
        $this->setEntityClass(LinkRecuperacaoAdministrador::class);
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('Users', ['foreignKey' => 'user_id', 'joinType' => 'INNER']);

        $this->adicionarAuditoria('recuperacao_administrador', mascararAlteracoes: true);
    }

    /**
     * @param string $token
     * @return string O que fica no banco e na sessão no lugar do token.
     */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Cria o link do usuário no lugar do que houver e devolve o token (64 caracteres hexadecimais), que só
     * existe aqui e no endereço.
     *
     * @param \App\Model\Entity\User $user Lido com a linha travada.
     * @param bool $permiteNovaSenha
     * @param \Cake\I18n\DateTime $expira
     * @return string
     */
    public function criarToken(User $user, bool $permiteNovaSenha, DateTime $expira): string
    {
        $this->deleteAll(['user_id' => $user->id]);

        $token = bin2hex(random_bytes(32));
        $link = $this->newEmptyEntity();
        $link->user_id = $user->id;
        $link->token_hash = self::hash($token);
        $link->expires = $expira->getTimestamp();
        $link->permite_nova_senha = $permiteNovaSenha;
        $link->tfa_ultimo_passo = LinkRecuperacaoAdministrador::ultimoPassoDoUsuario($user);
        $this->saveOrFail($link, ['atomic' => false, 'auditoria_acao' => 'geracao']);

        return $token;
    }

    /**
     * O link do hash, com o usuário, se ele vale: não venceu, o usuário ainda é administrador e não entrou com
     * o 2FA depois de o link ser gerado. Não o consome.
     *
     * @param string $hash
     * @return \App\Model\Entity\LinkRecuperacaoAdministrador|null
     */
    public function validarHash(string $hash): ?LinkRecuperacaoAdministrador
    {
        $link = $this->find()
            ->contain('Users')
            ->where([
                $this->aliasField('token_hash') => $hash,
                $this->aliasField('expires') . ' >' => DateTime::now()->getTimestamp(),
                'Users.root' => true,
            ])
            ->first();

        return $link instanceof LinkRecuperacaoAdministrador && !$link->anuladoPeloLogin($link->user) ? $link : null;
    }

    /**
     * Apaga o link do usuário, se houver.
     *
     * @param int $userId
     * @param string $acao O nome da ação na trilha de auditoria.
     * @return bool Falso se não havia.
     */
    public function encerrar(int $userId, string $acao): bool
    {
        $link = $this->find()->where(['user_id' => $userId])->first();
        if (!$link instanceof LinkRecuperacaoAdministrador) {
            return false;
        }

        return $this->delete($link, ['atomic' => false, 'auditoria_acao' => $acao]);
    }
}
