<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\RecuperacaoSenhaPedido;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\Utility\Security;

/**
 * Pedidos recentes de recuperação de senha, para o limite por conta e por IP.
 *
 * A janela é igual à validade do link: quem esgota o limite da conta de outra pessoa só faz chegarem a
 * ela links que ainda funcionam, e não a impede de recuperar a senha. O pedido recusado não conta, para
 * o limite não se prolongar enquanto alguém insiste.
 *
 * @method \App\Model\Entity\RecuperacaoSenhaPedido newEmptyEntity()
 * @method \App\Model\Entity\RecuperacaoSenhaPedido saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @extends \Cake\ORM\Table<array{}>
 */
class RecuperacoesSenhaPedidosTable extends Table
{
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
        // Sempre nesta ordem: as travas de dois pedidos simultâneos não se cruzam.
        $limites = [
            $this->chave('ip', $ip) => self::LIMITE_POR_IP,
            $this->chave('conta', $email) => self::LIMITE_POR_CONTA,
        ];

        return $this->getConnection()->transactional(function () use ($limites): bool {
            $agora = DateTime::now()->getTimestamp();

            foreach ($limites as $chave => $limite) {
                // Sem a trava, pedidos simultâneos leriam a mesma contagem e passariam todos.
                $this->getConnection()->execute(
                    'SELECT pg_advisory_xact_lock(hashtextextended(:chave, 0))',
                    ['chave' => $chave],
                );
                $usados = $this->find()->where(['chave' => $chave, 'expires >' => $agora])->count();
                if ($usados >= $limite) {
                    return false;
                }
            }

            $this->deleteAll(['expires <=' => $agora]);
            foreach (array_keys($limites) as $chave) {
                $pedido = $this->newEmptyEntity();
                $pedido->chave = $chave;
                $pedido->expires = $agora + self::JANELA_SEGUNDOS;
                $this->saveOrFail($pedido);
            }

            return true;
        });
    }

    /**
     * @param string $tipo
     * @param string $valor
     * @return string
     */
    private function chave(string $tipo, string $valor): string
    {
        return hash_hmac('sha256', $tipo . ':' . $valor, Security::getSalt());
    }
}
