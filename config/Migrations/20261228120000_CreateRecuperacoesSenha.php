<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Recuperação de senha por e-mail: os links em aberto (só o hash do token) e os pedidos recentes, que
 * contam para o limite por conta e por IP.
 *
 * `expires` em segundos (época Unix), como na tabela `sessions`: mudar o fuso horário da instalação não
 * estica nem encurta a validade.
 */
class CreateRecuperacoesSenha extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('recuperacoes_senha')
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('token_hash', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('expires', 'biginteger', ['null' => false])
            ->addIndex(['token_hash'], ['unique' => true])
            ->addIndex(['user_id'])
            ->addIndex(['expires'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->create();

        $this->table('recuperacoes_senha_pedidos')
            // HMAC do IP ou do e-mail digitado: nenhum dos dois fica legível no banco.
            ->addColumn('chave', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('expires', 'biginteger', ['null' => false])
            ->addIndex(['chave', 'expires'])
            ->addIndex(['expires'])
            ->create();
    }
}
