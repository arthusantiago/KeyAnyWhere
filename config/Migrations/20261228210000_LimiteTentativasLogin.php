<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Limite de tentativas do login: as tentativas recentes, por conta e por IP, e o último código do segundo
 * fator aceito de cada usuário, para um código só valer uma vez.
 *
 * `expires` em segundos (época Unix), como na tabela `sessions`: mudar o fuso horário da instalação não
 * estica nem encurta o bloqueio.
 */
class LimiteTentativasLogin extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('login_tentativas')
            // HMAC do IP, do e-mail digitado ou do id do usuário: nada fica legível no banco.
            ->addColumn('chave', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('expires', 'biginteger', ['null' => false])
            ->addIndex(['chave', 'expires'])
            ->addIndex(['expires'])
            ->create();

        $this->table('users')
            // O número do intervalo de 30 segundos do código.
            ->addColumn('tfa_ultimo_passo', 'biginteger', ['null' => true, 'default' => null])
            ->update();
    }
}
