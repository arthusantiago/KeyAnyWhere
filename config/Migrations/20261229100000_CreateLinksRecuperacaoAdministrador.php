<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Recuperação do administrador que perdeu o segundo fator: o link em aberto (só o hash do token), um por
 * usuário.
 *
 * `expires` em segundos (época Unix), como na tabela `recuperacoes_senha`: mudar o fuso horário da instalação
 * não estica nem encurta a validade.
 */
class CreateLinksRecuperacaoAdministrador extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('links_recuperacao_administrador')
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('token_hash', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('expires', 'biginteger', ['null' => false])
            // Se o link permite criar outra senha; sem isso, ele pede a atual.
            ->addColumn('permite_nova_senha', 'boolean', ['null' => false, 'default' => false])
            // O users.tfa_ultimo_passo de quando o link foi gerado: um login com o 2FA depois disso o anula.
            ->addColumn('tfa_ultimo_passo', 'biginteger', ['null' => true, 'default' => null])
            ->addIndex(['user_id'], ['unique' => true])
            ->addIndex(['token_hash'], ['unique' => true])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->create();
    }
}
