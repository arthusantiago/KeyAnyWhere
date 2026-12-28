<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\RecuperacaoSenha;
use Cake\Event\EventInterface;
use Cake\Http\Response;

/**
 * Recuperação de senha por e-mail, sem login. Endereços fixos (config/routes.php), que vão nos e-mails:
 * `/users/esqueci-senha` e `/users/redefinir-senha/<token>`.
 */
class RecuperacaoSenhaController extends AppController
{
    /** O hash do token do link aberto. */
    public const SESSAO = 'Kaw.RecuperacaoSenha.tokenHash';

    /** A mesma para todo pedido: conta existente ou não, e-mail inválido, limite atingido. */
    private const RESPOSTA_PEDIDO =
        'Se houver uma conta com o e-mail informado, ele receberá o link para criar uma nova senha.';

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event.
     * @return void
     */
    public function beforeFilter(EventInterface $event)
    {
        parent::beforeFilter($event);

        $this->Authentication->allowUnauthenticated(['solicitar', 'redefinir']);
        $this->viewBuilder()->setLayout('login');
        // O endereço do primeiro acesso tem o token: não pode ir no Referer nem ficar em cache.
        $this->response = $this->response->withDisabledCache()->withHeader('Referrer-Policy', 'no-referrer');
    }

    /**
     * Pedido do link (`/users/esqueci-senha`). A resposta é sempre a mesma, exista a conta ou não.
     *
     * @param \App\Service\RecuperacaoSenha $recuperacao Injetado pelo container.
     * @return \Cake\Http\Response|null
     */
    public function solicitar(RecuperacaoSenha $recuperacao): ?Response
    {
        $this->request->allowMethod(['get', 'post']);

        if (!$recuperacao->disponivel()) {
            $this->Flash->error('A recuperação de senha não está disponível. Fale com o administrador do sistema.');

            return $this->redirect(['controller' => 'Users', 'action' => 'login']);
        }

        if ($this->request->is('post')) {
            $recuperacao->pedir($this->request->getData('email'), (string)$this->request->clientIp());
            $this->Flash->success(self::RESPOSTA_PEDIDO);

            return $this->redirect(['action' => 'solicitar']);
        }

        return null;
    }

    /**
     * Cadastro da senha nova (`/users/redefinir-senha/<token>`).
     *
     * @param \App\Service\RecuperacaoSenha $recuperacao Injetado pelo container.
     * @param string|null $token Só no primeiro acesso, pelo link do e-mail.
     * @return \Cake\Http\Response|null
     */
    public function redefinir(RecuperacaoSenha $recuperacao, ?string $token = null): ?Response
    {
        $this->request->allowMethod($token === null ? ['get', 'post'] : ['get']);

        if (!$recuperacao->sistemaConfigurado()) {
            return $this->redirect(['controller' => 'Users', 'action' => 'login']);
        }

        if ($token !== null) {
            return $this->guardarLink($recuperacao, $token);
        }

        $hash = $this->request->getSession()->read(self::SESSAO);
        if (!is_string($hash) || !$recuperacao->linkValido($hash)) {
            return $this->recusarLink();
        }

        return $this->request->is('post') ? $this->trocarSenha($recuperacao, $hash) : null;
    }

    /**
     * Primeiro acesso: o hash do token vai para a sessão e a página segue para o mesmo endereço sem o
     * token. Por uma página com refresh, e não por um redirect: depois do clique num e-mail aberto no
     * navegador, o redirect ainda conta como navegação de outro site e não leva o cookie da sessão
     * (SameSite=Strict); o refresh é uma navegação do próprio sistema.
     *
     * O link que não vale segue o mesmo caminho e é recusado no endereço sem o token.
     *
     * @param \App\Service\RecuperacaoSenha $recuperacao
     * @param string $token
     * @return \Cake\Http\Response
     */
    private function guardarLink(RecuperacaoSenha $recuperacao, string $token): Response
    {
        $sessao = $this->request->getSession();
        $hash = $recuperacao->abrirLink($token);
        if ($hash === null) {
            $sessao->delete(self::SESSAO);
        } else {
            // Sessão nova ao ganhar acesso (evita fixação de sessão).
            $sessao->renew();
            $sessao->write(self::SESSAO, $hash);
        }

        return $this->render('abrindo');
    }

    /**
     * @return \Cake\Http\Response|null
     */
    private function recusarLink(): ?Response
    {
        $this->request->getSession()->delete(self::SESSAO);
        $this->Flash->error('O link de recuperação de senha não é válido ou já venceu. Peça um novo.');

        return $this->redirect(['action' => 'solicitar']);
    }

    /**
     * @param \App\Service\RecuperacaoSenha $recuperacao
     * @param string $hash
     * @return \Cake\Http\Response|null
     */
    private function trocarSenha(RecuperacaoSenha $recuperacao, string $hash): ?Response
    {
        // O campo pode faltar ou vir como array num POST forjado: vira senha vazia, recusada na validação.
        $senha = $this->request->getData('password');
        $user = $recuperacao->redefinir($hash, is_string($senha) ? $senha : '');
        if ($user === null) {
            return $this->recusarLink();
        }

        if ($user->hasErrors()) {
            $this->Flash->error('A senha não foi alterada', ['params' => ['mensagens' => $user->getErrors()]]);

            return null;
        }

        $this->request->getSession()->delete(self::SESSAO);
        // Sem isto, a sessão deste navegador seria gravada de novo no fim da requisição, ainda com o login.
        $this->Authentication->logout();
        $this->Flash->success('Senha alterada. Entre com a nova senha e o código do segundo fator.');

        return $this->redirect(['controller' => 'Users', 'action' => 'login']);
    }
}
