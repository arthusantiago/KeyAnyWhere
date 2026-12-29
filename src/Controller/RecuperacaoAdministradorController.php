<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\LinkRecuperacaoAdministrador;
use App\Model\Table\LinksRecuperacaoAdministradorTable;
use App\Service\DadosCadastro2fa;
use App\Service\RecuperacaoAdministradorLink;
use App\Service\RecuperacaoSenha;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use SensitiveParameter;

/**
 * O link que devolve o acesso ao administrador que perdeu o segundo fator, sem login
 * (`/users/recuperar-administrador/<token>`, gerado pelo `bin/cake recuperar_administrador`): a pessoa digita
 * a senha, atual ou nova conforme o link, e cadastra o celular novo. As regras estão em
 * Service\RecuperacaoAdministradorLink.
 */
class RecuperacaoAdministradorController extends AppController
{
    /**
     * Na sessão: o hash do token (`link`) e o que foi conferido na etapa da senha (`marca`, `segredo` e
     * `senhaNova`; ver RecuperacaoAdministradorLink).
     */
    public const SESSAO = 'Kaw.RecuperacaoAdministrador';

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event.
     * @return void
     */
    public function beforeFilter(EventInterface $event)
    {
        parent::beforeFilter($event);

        $this->Authentication->allowUnauthenticated(['index']);
        $this->viewBuilder()->setLayout('login');
        // O endereço do primeiro acesso tem o token: não pode ir no Referer nem ficar em cache.
        $this->response = $this->response->withDisabledCache()->withHeader('Referrer-Policy', 'no-referrer');
    }

    /**
     * @param \App\Service\RecuperacaoAdministradorLink $recuperacao Injetado pelo container.
     * @param \App\Service\RecuperacaoSenha $recuperacaoSenha Injetado pelo container.
     * @param string|null $token Só no primeiro acesso, pelo link.
     * @return \Cake\Http\Response|null
     */
    public function index(
        RecuperacaoAdministradorLink $recuperacao,
        RecuperacaoSenha $recuperacaoSenha,
        #[SensitiveParameter]
        ?string $token = null,
    ): ?Response {
        $this->request->allowMethod($token === null ? ['get', 'post'] : ['get']);
        if ($token !== null) {
            return $this->guardarLink($token);
        }

        $link = $recuperacao->abrir($this->daSessao('link'));
        if ($link === null) {
            return $this->recusarLink();
        }

        if ($recuperacao->marcaVale($link->user, $this->daSessao('marca'))) {
            return $this->request->is('post')
                ? $this->conferirCodigo($recuperacao)
                : $this->mostrarCelularNovo($recuperacao, $link);
        }
        if ($this->request->is('post')) {
            return $this->receberSenha($recuperacao, $link);
        }
        $this->set('permiteNovaSenha', $link->permite_nova_senha);
        $this->set('recuperacaoSenhaDisponivel', $recuperacaoSenha->disponivel());

        return $this->render('senha');
    }

    /**
     * Primeiro acesso: o hash do token vai para a sessão, e a página segue para o endereço sem o token. Por um
     * refresh, e não por um redirect: depois do clique num e-mail, o redirect ainda conta como navegação de
     * outro site e não leva o cookie da sessão (SameSite=Strict).
     *
     * O link que não vale segue o mesmo caminho e é recusado no endereço sem o token.
     *
     * @param string $token
     * @return \Cake\Http\Response
     */
    private function guardarLink(#[SensitiveParameter] string $token): Response
    {
        $sessao = $this->request->getSession();
        // Sessão nova ao ganhar acesso (evita fixação de sessão); a senha é pedida de novo a cada link.
        $sessao->renew();
        $sessao->write(self::SESSAO, ['link' => LinksRecuperacaoAdministradorTable::hash($token)]);

        return $this->render('abrindo');
    }

    /**
     * A mesma mensagem para o link que não existe, venceu, foi usado, cancelado ou trocado por outro.
     *
     * @return \Cake\Http\Response|null
     */
    private function recusarLink(): ?Response
    {
        $this->request->getSession()->delete(self::SESSAO);
        $this->Flash->error(
            'O link para recuperar o acesso não é válido, já venceu ou já foi usado. Peça outro a quem cuida do '
            . 'servidor.',
        );

        return $this->redirect(['controller' => 'Users', 'action' => 'login']);
    }

    /**
     * @param \App\Service\RecuperacaoAdministradorLink $recuperacao
     * @param \App\Model\Entity\LinkRecuperacaoAdministrador $link
     * @return \Cake\Http\Response|null
     */
    private function receberSenha(
        RecuperacaoAdministradorLink $recuperacao,
        LinkRecuperacaoAdministrador $link,
    ): ?Response {
        $senha = $this->doFormulario('password');
        $conferido = $link->permite_nova_senha
            ? $recuperacao->conferirSenhaNova($link->user, $senha)
            : $recuperacao->conferirSenhaAtual($link->user, $senha, (string)$this->request->clientIp());

        if (is_array($conferido)) {
            $sessao = $this->request->getSession();
            $sessao->renew();
            $sessao->write(self::SESSAO, $conferido + ['link' => $link->token_hash]);
        } elseif ($conferido === null) {
            // A mesma mensagem no erro e no bloqueio, como no login.
            $this->Flash->error('Senha incorreta. Depois de várias tentativas, a tela fica bloqueada por 15 minutos.');
        } else {
            $this->Flash->error('A senha não foi aceita', ['params' => ['mensagens' => $conferido->getErrors()]]);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * O segredo mostrado ainda não vale para o login: só é gravado com o código certo.
     *
     * @param \App\Service\RecuperacaoAdministradorLink $recuperacao
     * @param \App\Model\Entity\LinkRecuperacaoAdministrador $link
     * @return \Cake\Http\Response
     */
    private function mostrarCelularNovo(
        RecuperacaoAdministradorLink $recuperacao,
        LinkRecuperacaoAdministrador $link,
    ): Response {
        $this->set('dados2fa', DadosCadastro2fa::doUsuario(
            $recuperacao->comSegredo($link->user, $this->daSessao('segredo')),
            280,
        ));

        return $this->render('celular');
    }

    /**
     * @param \App\Service\RecuperacaoAdministradorLink $recuperacao
     * @return \Cake\Http\Response|null
     */
    private function conferirCodigo(RecuperacaoAdministradorLink $recuperacao): ?Response
    {
        $resultado = $recuperacao->concluir(
            $this->daSessao('link'),
            [
                'marca' => $this->daSessao('marca'),
                'segredo' => $this->daSessao('segredo'),
                'senhaNova' => $this->daSessao('senhaNova'),
            ],
            $this->doFormulario('codigo'),
            (string)$this->request->clientIp(),
        );
        if ($resultado !== RecuperacaoAdministradorLink::CONCLUIDO) {
            if ($resultado === RecuperacaoAdministradorLink::CODIGO_RECUSADO) {
                $this->Flash->error(
                    'Código incorreto. Confira se a data e a hora do celular estão certas. Depois de várias '
                    . 'tentativas, a tela fica bloqueada por 15 minutos.',
                );
            }

            // O que não vale mais é recusado no endereço sem o token, com a mensagem de sempre.
            return $this->redirect(['action' => 'index']);
        }

        $this->request->getSession()->delete(self::SESSAO);
        // Sem isto, a sessão deste navegador seria gravada de novo no fim da requisição, ainda com o login.
        $this->Authentication->logout();
        $this->Flash->success('Celular novo cadastrado. Entre com a sua senha e o próximo código do aplicativo.');

        return $this->redirect(['controller' => 'Users', 'action' => 'login']);
    }

    /**
     * @param string $chave
     * @return string Vazio se não há nada guardado.
     */
    private function daSessao(string $chave): string
    {
        $valor = $this->request->getSession()->read(self::SESSAO . '.' . $chave);

        return is_string($valor) ? $valor : '';
    }

    /**
     * O campo pode faltar ou vir como array num POST forjado: vira texto vazio, recusado como errado.
     *
     * @param string $campo
     * @return string
     */
    private function doFormulario(string $campo): string
    {
        $valor = $this->request->getData($campo);

        return is_string($valor) ? $valor : '';
    }
}
