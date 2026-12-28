<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\User;

/**
 * Envia os e-mails da recuperação de senha.
 *
 * Registrada no container de dependências (Application::services()); um plugin pode trocar a
 * implementação no services() dele (ex.: entregar o pedido a um serviço de mensagens). As telas, os
 * limites, o token e a troca da senha continuam no core.
 *
 * Os dois envios são chamados depois de a resposta sair. Um erro (retorno `false` ou exceção) só vai
 * para o log: a pessoa sempre vê a mesma resposta.
 */
interface EnviadorRecuperacaoSenhaInterface
{
    /**
     * Se a instalação consegue enviar. Sem isso, o login não mostra o link e a tela do pedido não abre.
     * É consultado a cada abertura da tela de login: não deve fazer chamada de rede.
     *
     * @return bool
     */
    public function disponivel(): bool;

    /**
     * Envia (ou manda enviar) o link de recuperação.
     *
     * Não recebe o token: quem monta o e-mail o cria, com RecuperacoesSenhaTable::criarToken(), na hora de
     * enviar. Assim ele não passa por filas nem por outros sistemas.
     *
     * @param \App\Model\Entity\User $user
     * @return bool
     */
    public function enviarRecuperacao(User $user): bool;

    /**
     * Avisa a pessoa de que a senha dela foi trocada, por qualquer caminho.
     *
     * @param \App\Model\Entity\User $user
     * @return bool
     */
    public function avisarSenhaAlterada(User $user): bool;
}
