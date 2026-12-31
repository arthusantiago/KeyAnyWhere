<?php
/**
 * @var \App\View\AppView $this
 * @var mixed $query
 */
?>
<div class="row">
    <div class="col-sm mb-3">
        <span class="titulo"><?=__('Categorias')?></span>
    </div>
    <div class="col-sm mb-3 text-end">
        <?= $this->element('Diversos/btnNovo', ['parametros' => ['controller' => 'Categorias', 'texto' => 'Categoria']])?>
    </div>
</div>
<div class="table-responsive">
    <table class="table table-borderless table-striped table-hover">
        <thead>
            <tr class="text-center titulo-coluna-tabela">
                <th><?=__('Nome')?></th>
                <th><?=__('Ações')?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($query as $categoria): ?>
            <?php
            $quantidade = $categoria->quantidade_entradas;
            $aviso = $quantidade > 0 ? __n(
                '{0} entrada desta categoria também será excluída, com a senha dela. Isso não pode ser desfeito.',
                '{0} entradas desta categoria também serão excluídas, com as senhas delas. Isso não pode ser desfeito.',
                $quantidade,
                $quantidade,
            ) : '';
            ?>
            <tr class="text-center">
                <td>
                    <a class="link-primary" href="<?=$this->Url->build(['controller' => 'Categorias', 'action' => 'listagemEntradas', $categoria->id])?>">
                        <?=h($categoria->nomeExibicao())?>
                    </a>
                </td>
                <td>
                    <div class="btn-group btn-group-sm botoes" role="group">
                        <?=$this->element('Diversos/btnEditar', ['parametros' => ['controller' => 'Categorias', 'id' => $categoria->id]])?>
                        <?=$this->element('Diversos/btnExcluir', ['idRegistro' => $categoria->id, 'tipo' => 'button', 'aviso' => $aviso])?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<br>
<?= $this->element('paginacao');?>
<?=$this->element('Diversos/modalExcluir', ['parametros' => ['controller' => 'Categorias']])?>
