<?php
declare(strict_types=1);

namespace App\Mailer;

use App\Model\Entity\User;
use Cake\Mailer\Mailer;
use Cake\Mailer\Message;
use function Cake\I18n\__;

/**
 * E-mails da recuperação de senha, em HTML e texto, no idioma da instalação.
 */
class RecuperacaoSenhaMailer extends Mailer
{
    /**
     * @param \App\Model\Entity\User $user
     * @param string $link O endereço com o token.
     * @return void
     */
    public function recuperacao(User $user, string $link): void
    {
        $this->preparar($user, __('Recuperação de senha do KeyAnyWhere'), 'recuperacao_senha');
        $this->setViewVars(['link' => $link]);
    }

    /**
     * @param \App\Model\Entity\User $user
     * @return void
     */
    public function senhaAlterada(User $user): void
    {
        $this->preparar($user, __('Sua senha do KeyAnyWhere foi alterada'), 'senha_alterada');
    }

    /**
     * @param \App\Model\Entity\User $user
     * @param string $assunto
     * @param string $template
     * @return void
     */
    private function preparar(User $user, string $assunto, string $template): void
    {
        $this
            ->setTo($user->email)
            ->setSubject($assunto)
            ->setEmailFormat(Message::MESSAGE_BOTH)
            ->setViewVars(['assunto' => $assunto, 'nome' => $user->username]);
        $this->viewBuilder()->setTemplate($template)->setLayout('sistema');
    }
}
