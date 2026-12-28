<?php
/**
 * Cadastro da senha nova. O token do link já está na sessão: não aparece no endereço nem no formulário.
 *
 * @var \App\View\AppView $this
 */
  echo $this->Form->create(null, ['url' => ['controller' => 'RecuperacaoSenha', 'action' => 'redefinir']]);
  $this->Form->secure(['password']);
?>
<div id="div-login-externa">
  <div id="div-login-interna">
    <div id="div-logo" class="mb-4">
      <?= $this->Html->image('logo-kaw.png', ['id' => 'login-logo-kaw']) ?>
    </div>
    <div class="mb-3 elementoInterno">
      <label for="password" class="form-label text-light"><?= __('Nova senha') ?></label>
      <div class="input-group">
        <input type="password" class="form-control" id="password" name="password" autocomplete="new-password" placeholder="************" minlength="12" maxlength="255" required autofocus>
        <div class="btn-group">
          <button type="button" class="btn btn-secondary btn-revelar" data-revelar="password">
              <i class="bi bi-eye" aria-hidden="true" title="<?= __('Revelar') ?>" data-revelar="password"></i>
          </button>
        </div>
      </div>
    </div>
    <div class="mb-3 elementoInterno text-light">
      <?= __('A senha criada precisa atender todos os requisitos abaixo') ?>:
      <ul class="mb-0">
        <li><?= __('No mínimo 12 caracteres') ?></li>
        <li><?= __('Precisa conter letras, números e caracteres especiais como') ?>: !@#$%^&amp;*()-_=+</li>
      </ul>
    </div>
    <div class="mb-3 text-end elementoInterno">
      <button class="btn btn-primary" type="submit"><?= __('Salvar nova senha') ?></button>
    </div>
  </div>
</div>
<?= $this->Form->end(['data-type' => 'hidden']); ?>
