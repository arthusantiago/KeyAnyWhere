<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Entrada[]|\Cake\Collection\CollectionInterface $entradas
 * @var \App\Model\Entity\Categoria $categoria
 */
?>
<!-- usado para marcar em qual categoria o usuário está -->
<input type="hidden" id="id-categoria-selecionada" value="<?=$categoria->id?>">
<?=$this->Html->script('categorias.js', ['block' => 'script-first-load']);?>

<div class="row">
    <div class="col-sm mb-3">
        <span class="titulo"><?=h($categoria->nomeExibicao())?></span>
    </div>
    <div class="col-sm mb-3 text-end">
        <?=$this->element('Diversos/btnNovo', ['parametros' => ['controller' => 'entradas', 'texto' => 'Entrada', '?' => ['categoria' => $categoria->id]]])?>
    </div>
</div>

<div class="table-responsive">
    <table class="table table-borderless table-striped table-hover">
        <thead>
            <tr class="text-center titulo-coluna-tabela">
                <th><?=__('Título')?></th>
                <th><?=__('Ações')?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($entradas as $entrada): ?>
                <tr class="text-center">
                    <?php if (empty($entrada->linkExibicao())): ?>
                        <td><?=h($entrada->tituloExibicao())?></td>
                    <?php else: ?>
                        <td>
                            <a href="<?=h($entrada->linkExibicao())?>" target="_blank" class="text-decoration-none">
                                <?=h($entrada->tituloExibicao())?>
                            </a>
                        </td>
                    <?php endif; ?>
                    <td>
                        <div class="btn-group btn-group-sm botoes" role="group">
                            <button type="button" class="btn btn-outline-secondary btn-clipboard" data-clipboard-entrada-id="<?=$entrada->id?>" data-clipboard-tipo="user" title="<?=h(__('Copiar usuário'))?>">
                                <i class="bi bi-person-fill"></i><?=__('Usuário')?>
                            </button>
                            <button type="button" class="btn btn-outline-secondary  btn-clipboard" data-clipboard-entrada-id="<?=$entrada->id?>" data-clipboard-tipo="password" title="<?=h(__('Copiar senha'))?>">
                                <i class="bi bi-key-fill"></i><?=__('Senha')?>
                            </button>
                            <div class="btn-group" role="group">
                                <button id="btnGroupDrop" type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"></button>
                                <ul class="dropdown-menu">
                                    <li>
                                        <a class="dropdown-item" href="<?=$this->Url->build(['controller' => 'Entradas', 'action' => 'edit', $entrada->id])?>">
                                            <i class="bi bi-pencil-fill"></i><?=__('Editar')?>
                                        </a>
                                    </li>
                                    <li><?=$this->element('Diversos/btnExcluir', ['idRegistro' => $entrada->id])?></li>
                                </ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?=$this->element('paginacao');?>
<?=$this->element('Diversos/modalExcluir', ['parametros' => ['controller' => 'Entradas']])?>
<br><br>