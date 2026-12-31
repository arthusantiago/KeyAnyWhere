<?php

/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Categoria[]|\Cake\Collection\CollectionInterface $categorias
 * @var \App\Model\Entity\Entrada $entrada
 * @var int $categoria_selecionada Categoria já escolhida (0: nenhuma)
 */

// O que a pessoa digitou, quando o formulário volta com erro. A senha não volta para a página.
$digitado = function (string $campo): string {
  $valor = $this->request->getData($campo);

  return is_string($valor) ? h($valor) : '';
};
?>
<!-- usado para marcar em qual categoria o usuário está -->
<input type="hidden" id="id-categoria-selecionada" value="<?= h($categoria_selecionada) ?>">
<?= $this->Html->script('categorias.js', ['block' => 'script-first-load']); ?>

<div class="row">
  <div class="col-sm-auto">
    <?= $this->element(
      'breadcrumb',
      ['caminho' => [
        'Categorias',
        'Nova entrada',
      ]]
    ); ?>
  </div>
</div>

<div class="row">
  <div class="col-sm-auto mb-3">
    <span class="titulo"><?= __('Nova entrada') ?></span>
  </div>
</div>

<?= $this->Form->create($entrada) ?>
<?php $this->Form->secure([
  'titulo',
  'username',
  'password',
  'link',
  'categoria_id',
  'anotacoes'
]); ?>
<div class="row">
  <div class="col-sm mb-3">
    <label for="titulo" class="form-label"><?= __('Título') ?></label>
    <input type="text" class="form-control inputs" name="titulo" id="titulo" value="<?= $digitado('titulo') ?>" maxlength="87" required>
  </div>
  <div class="col-sm mb-3">
    <label for="username" class="form-label"><?= __('Usuário') ?></label>
    <input type="text" class="form-control inputs" name="username" id="username" value="<?= $digitado('username') ?>" maxlength="472">
  </div>
</div>
<div class="row">
  <div class="col-sm mb-3">
    <label for="password" class="form-label"><?= __('Senha') ?></label>
    <div class="input-group">
      <input type="password" class="form-control inputs pwd" name="password" id="password" maxlength="472" autocomplete="new-password">
      <div class="btn-group">
        <button type="button" class="btn btn-secondary btn-revelar" data-revelar="password">
          <i class="bi bi-eye" aria-hidden="true" title="<?= h(__('Revelar')) ?>" data-revelar="password"></i>
        </button>
        <button type="button" class="btn btn-secondary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false"></button>
        <ul class="dropdown-menu">
          <li><a class="dropdown-item" id="btn-gerador-senha" href="#" data-bs-toggle="modal" data-bs-target="#modalGeradorSenha"><?= __('Gerador de senha') ?></a></li>
        </ul>
      </div>
      <?= $this->element('Diversos/feedbackPasswordInsecure') ?>
    </div>
  </div>
  <div class="col-sm mb-3">
    <label for="link" class="form-label"><?= __('Link') ?></label>
    <input type="url" class="form-control inputs" name="link" id="link" value="<?= $digitado('link') ?>" maxlength="400" placeholder="<?= __('https://link-de-acesso.com.br') ?>">
  </div>
</div>
<div class="row">
  <div class="col-sm-6 mb-3">
    <label for="categoria_id" class="form-label"><?= __('Categoria') ?></label>
    <select class="form-select inputs" id="categoria_id" name="categoria_id" required>
      <option value="" disabled selected><?= __('Escolha a categoria') ?></option>
      <?php foreach ($categorias as $categoria): ?>
        <option value="<?= $categoria->id ?>" <?= $categoria->id === $categoria_selecionada ? 'selected' : '' ?>>
          <?= h($categoria->nomeExibicao()) ?>
        </option>
      <?php endforeach ?>
    </select>
  </div>
</div>
<div class="row">
  <div class="col-sm mb-3">
    <label for="anotacoes" class="form-label"><?= __('Anotações') ?></label>
    <textarea class="form-control" id="anotacoes" name="anotacoes" maxlength="1000" rows="7"><?= $digitado('anotacoes') ?></textarea>
  </div>
</div>
<div class="row">
  <div class="col-sm mb-3 text-end">
    <?= $this->element('Diversos/btnSalvar') ?>
  </div>
</div>
<?= $this->Form->end(); ?>
<?= $this->element('geradorSenha') ?>