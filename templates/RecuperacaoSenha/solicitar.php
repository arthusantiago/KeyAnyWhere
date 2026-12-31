<?php
/**
 * Esqueci minha senha: pedido do link por e-mail.
 *
 * @var \App\View\AppView $this
 */
  echo $this->Form->create(null, ['url' => ['controller' => 'RecuperacaoSenha', 'action' => 'solicitar']]);
  $this->Form->secure(['email']);
?>
<div id="div-login-externa">
  <div id="div-login-interna">
    <div id="div-logo" class="mb-4">
      <?= $this->Html->image('logo-kaw.png', ['id' => 'login-logo-kaw']) ?>
    </div>
    <div class="mb-3 elementoInterno text-light">
      <?= __('Informe o e-mail da sua conta. Enviaremos um link para você criar uma nova senha.') ?>
    </div>
    <div class="mb-3 elementoInterno">
      <label for="email" class="form-label text-light"><?= __('E-mail') ?></label>
      <input type="email" class="form-control" id="email" name="email" autocomplete="email" placeholder="<?= h(__('seu@email.com')) ?>" maxlength="100" required autofocus>
    </div>
    <div class="mb-3 elementoInterno d-flex justify-content-between align-items-center">
      <?= $this->Html->link(
        __('Voltar para o login'),
        ['controller' => 'Users', 'action' => 'login'],
        ['class' => 'text-light'],
      ) ?>
      <button class="btn btn-primary text-nowrap ms-2" type="submit"><?= __('Enviar link') ?></button>
    </div>
  </div>
</div>
<?= $this->Form->end(['data-type' => 'hidden']); ?>
