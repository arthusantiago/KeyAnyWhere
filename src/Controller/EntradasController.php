<?php
declare(strict_types=1);

namespace App\Controller;

use App\Criptografia\DescriptografiaException;
use App\Model\Entity\Entrada;
use App\Service\VerificadorSenhaInseguraInterface;
use Cake\Event\EventInterface;
use Cake\Routing\Router;
use function Cake\I18n\__;

/**
 * Entradas Controller
 *
 * @property \App\Model\Table\EntradasTable $Entradas
 * @method \App\Model\Entity\Entrada[]|\Cake\Datasource\ResultSetInterface paginate($object = null, array $settings = [])
 */
class EntradasController extends AppController
{
    use DadoIlegivelTrait;

    private string $contentType = 'application/json; charset=UTF-8';
    private string $msgHttpCode400 = 'Dados invalidos enviados ao servidor';

    /**
     * beforeFilter callback.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event.
     * @return void
     */
    public function beforeFilter(EventInterface $event)
    {
        parent::beforeFilter($event);
        // desabilitando o cache por segurança.
        $this->response = $this->response->withDisabledCache();
        $this->FormProtection->setConfig('unlockedActions', ['busca', 'senhaInsegura', 'clipboard', 'delete']);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $entrada = $this->Entradas->newEmptyEntity();
        // Categoria já escolhida no formulário: a que foi enviada, quando ele volta com erro, ou a do botão de nova
        // entrada da listagem da categoria.
        $categoria_selecionada = (int)$this->request->getData('categoria_id', $this->request->getQuery('categoria', 0));
        if ($this->request->is('post')) {
            $entrada = $this->Entradas->patchEntity($entrada, $this->request->getData());

            if ($this->Entradas->save($entrada)) {
                $this->Flash->success(__('Salvo com sucesso'));
                $this->Entradas->reordenar($entrada->categoria_id);

                return $this->redirect(['action' => 'edit', $entrada->id]);
            }
            $this->Flash->error('', ['params' => ['mensagens' => $entrada->getErrors()]]);
        }

        $categorias = $this->Entradas->Categorias
        ->find('all')
        ->orderBy(['posicao']);

        $this->set(compact('entrada', 'categorias', 'categoria_selecionada'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Entrada id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit(?string $id)
    {
        $entrada = $this->Entradas->get($id, contain: ['Categorias']);
        $ilegiveis = $entrada->camposIlegiveis();
        if ($ilegiveis !== []) {
            $this->recusaEdicaoIlegivel('entrada', $entrada->id, $ilegiveis);

            return $this->redirect([
                'controller' => 'Categorias',
                'action' => 'listagemEntradas',
                $entrada->categoria_id,
            ]);
        }

        if ($this->request->is(['patch', 'post', 'put'])) {
            $entrada = $this->Entradas->patchEntity($entrada, $this->request->getData());
            if ($this->Entradas->save($entrada)) {
                $this->Flash->success(__('Salvo com sucesso'));
                $this->Entradas->reordenar($entrada->categoria_id);
            } elseif ($this->Entradas->mensagemRegistroExcluido($entrada) !== null) {
                $this->Flash->error($this->Entradas->mensagemRegistroExcluido($entrada));

                return $this->redirect($this->ondeAEntradaEstava($entrada));
            } else {
                $this->Flash->error('', ['params' => ['mensagens' => $entrada->getErrors()]]);
            }

            return $this->redirect(['action' => 'edit', $entrada->id]);
        }

        $categorias = $this->Entradas->Categorias
            ->find('all')
            ->orderBy(['posicao']);

        $this->set(compact('entrada', 'categorias'));
    }

    /**
     * Para onde voltar quando a entrada não existe mais: a listagem da categoria em que ela estava, ou a lista de
     * categorias se a categoria também foi excluída.
     *
     * @param \App\Model\Entity\Entrada $entrada
     * @return array<int|string, mixed>
     */
    private function ondeAEntradaEstava(Entrada $entrada): array
    {
        $idCategoria = $entrada->getOriginal('categoria_id');
        if (!$this->Entradas->Categorias->exists(['id' => $idCategoria])) {
            return ['controller' => 'Categorias', 'action' => 'index'];
        }

        return ['controller' => 'Categorias', 'action' => 'listagemEntradas', $idCategoria];
    }

    /**
     * Delete method
     *
     * @param string|null $id Entrada id.
     * @return \Cake\Http\Response|null|void Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete()
    {
        $this->request->allowMethod(['post', 'delete']);
        $entrada = $this->Entradas->get($this->request->getData('id'));
        if ($this->Entradas->delete($entrada)) {
            $this->Flash->success(__('Excluído com sucesso'));
        } else {
            $this->Flash->error('', ['params' => ['mensagens' => $entrada->getErrors()]]);
        }

        return $this->redirect(['controller' => 'categorias', 'action' => 'listagemEntradas', $entrada->categoria_id]);
    }

    /**
     * Retorna o usuário ou senha de uma entrada.
     *
     * @param string|null $entrada_id Entrada id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function clipboard()
    {
        $this->request->allowMethod(['post']);
        $request = $this->request->getParsedBody();
        $erros = $this->Entradas
            ->getValidator('clipboard')
            ->validate($request, false);

        if ($erros) {
            return $this->response
                ->withType($this->contentType)
                ->withStatus(400, __($this->msgHttpCode400))
                ->withStringBody(json_encode($erros));
        }

        $entrada = $this->Entradas->get($request['id']);

        $tipo = $request['type'];

        try {
            $dado = $tipo === 'password' ? $entrada->passwordDescrip() : $entrada->usernameDescrip();
        } catch (DescriptografiaException) {
            $this->registraDadoIlegivel('entrada', $entrada->id, [$tipo]);

            return $this->response
                ->withType($this->contentType)
                ->withStatus(422)
                ->withStringBody((string)json_encode([
                    'mensagem' => __('Não foi possível ler este dado. Avise o administrador do sistema.'),
                ]));
        }

        return $this->response
            ->withType($this->contentType)
            ->withStringBody((string)json_encode(['data' => $dado]));
    }

    /**
     * Busca por entrada.
     *
     * Retorna JSON (não HTML) propositalmente: o cliente monta o resultado no DOM
     * via createElement/textContent (nunca innerHTML) para não expor um sink de
     * DOM XSS client-side, mesmo o título já vindo escapado nesse ponto.
     *
     * @return \Cake\Http\Response
     */
    public function busca()
    {
        $this->request->allowMethod(['post']);
        $request = $this->request->getParsedBody();
        $erros = $this->Entradas
            ->getValidator('busca')
            ->validate($request, false);

        if ($erros) {
            return $this->response
                ->withType($this->contentType)
                ->withStatus(400, __($this->msgHttpCode400))
                ->withStringBody(json_encode($erros));
        }

        $request['stringBusca'] = strtolower($request['stringBusca']);

        $query = $this->Entradas
            ->find()
            ->select(['id','titulo']);

        $resultado = [];
        /** @var \App\Model\Entity\Entrada $entrada */
        foreach ($query as $entrada) {
            if ($entrada->camposIlegiveis() !== []) {
                continue;
            }
            $texto = $entrada->tituloDescrip();

            if (str_contains(strtolower($texto), $request['stringBusca'])) {
                if (strlen($texto) > 30) {
                    $texto = substr($texto, 0, 30) . ' (...)';
                }

                $resultado[] = [
                    'titulo' => $texto,
                    'url' => Router::url(
                        ['controller' => 'Entradas', 'action' => 'edit', $entrada->id],
                        true,
                    ),
                ];
            }

            if (count($resultado) > 9) {
                break;
            }
        }

        return $this->response
            ->withType($this->contentType)
            ->withStringBody(json_encode($resultado));
    }

    /**
     * Recebe uma senha e verifica se ela está no catalogo de senhas inseguras.
     * Espera uma request com o header: 'Content-Type': 'application/json'
     * Espera uma request com JSON no formato: {"password":"senha-para-verificacao"}
     *
     * @access public
     * @param \App\Service\VerificadorSenhaInseguraInterface $verificador Injetado pelo container.
     * @return \Cake\Http\Response
     */
    public function senhaInsegura(VerificadorSenhaInseguraInterface $verificador)
    {
        $this->request->allowMethod(['post']);
        $request = $this->request->getParsedBody();
        $erros = $this->Entradas
            ->getValidator('senhaInsegura')
            ->validate($request, false);

        if ($erros) {
            return $this->response
                ->withType($this->contentType)
                ->withStatus(400, __($this->msgHttpCode400))
                ->withStringBody(json_encode($erros));
        }

        $resultado['localizado'] = $verificador->estaComprometida((string)$request['password']);

        return $this->response
            ->withType($this->contentType)
            ->withStringBody(json_encode($resultado));
    }
}
