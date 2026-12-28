<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\RecuperacaoSenhaPedido;
use Cake\ORM\Table;

/**
 * Pedidos recentes de recuperação de senha, para o limite por conta e por IP.
 *
 * A janela é igual à validade do link: quem esgota o limite da conta de outra pessoa só faz chegarem a
 * ela links que ainda funcionam, e não a impede de recuperar a senha.
 *
 * @method \App\Model\Entity\RecuperacaoSenhaPedido newEmptyEntity()
 * @method \App\Model\Entity\RecuperacaoSenhaPedido saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @extends \Cake\ORM\Table<array{}>
 */
class RecuperacoesSenhaPedidosTable extends Table
{
    use ContagemTentativasTrait;

    public const JANELA_SEGUNDOS = RecuperacoesSenhaTable::VALIDADE_SEGUNDOS;

    public const LIMITE_POR_CONTA = 5;

    /** Maior que o da conta: várias pessoas podem sair pelo mesmo IP. */
    public const LIMITE_POR_IP = 20;

    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('recuperacoes_senha_pedidos');
        $this->setEntityClass(RecuperacaoSenhaPedido::class);
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');
    }

    /**
     * Conta um pedido e diz se ele cabe nos limites.
     *
     * O limite da conta é pelo e-mail digitado, exista a conta ou não: a consulta e o tempo são os mesmos.
     *
     * @param string $ip
     * @param string $email Já em minúsculas e sem espaços.
     * @return bool
     */
    public function registrar(string $ip, string $email): bool
    {
        return $this->contar([
            $this->chave('ip', $ip) => self::LIMITE_POR_IP,
            $this->chave('conta', $email) => self::LIMITE_POR_CONTA,
        ], self::JANELA_SEGUNDOS);
    }
}
