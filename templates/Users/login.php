<?php
/**
 * @var \App\View\AppView $this
 * @var bool $recuperacaoSenhaDisponivel
 */
  echo $this->Form->create(null, ['url' => ['controller' => 'users', 'action' => 'login']]);
  $this->Form->secure([
    'email',
    'password',
    '2fa',
  ]);
?>
<div id="div-login-externa">
  <div id="div-login-interna">
    <div id="div-logo" class="mb-4">
      <?= $this->Html->image('logo-kaw.png', ['id' => 'login-logo-kaw']) ?>
    </div>
    <div class="mb-3 elementoInterno">
      <label for="email" class="form-label text-light"><?=__('Usuário')?></label>
      <input type="email" class="form-control " id="email" name="email" autocomplete="email" placeholder="<?= h(__('seu@email.com')) ?>" maxlength="100" required>
    </div>
    <div class="mb-3 elementoInterno">
      <label for="password" class="form-label text-light"><?=__('Senha')?></label>
      <div class="input-group">
        <input type="password" class="form-control" id="password" name="password" autocomplete="password" placeholder="******" minlength="12" required>
        <div class="btn-group">
          <button type="button" class="btn btn-secondary btn-revelar" data-revelar="password">
              <i class="bi bi-eye" aria-hidden="true" title="<?= h(__('Revelar')) ?>" data-revelar="password"></i>
          </button>
        </div>
      </div>
    </div>
    <div class="mb-3 elementoInterno">
      <label for="2fa" class="form-label text-light" title="<?= h(__('Segundo fator de autenticação')) ?> (2FA)"><?=__('Segundo fator de autenticação')?></label>
      <input type="number" class="form-control" id="2fa" name="2fa" autocomplete="one-time-code" minlength="6" placeholder="******" title="<?= h(__('Segundo fator de autenticação')) ?> (2FA)" required>
    </div>
    <br>
    <div class="mb-3 elementoInterno d-flex align-items-center">
      <?php if ($recuperacaoSenhaDisponivel): ?>
        <?= $this->Html->link(
          __('Esqueci minha senha'),
          ['controller' => 'RecuperacaoSenha', 'action' => 'solicitar'],
          ['class' => 'text-light'],
        ) ?>
      <?php endif; ?>
      <button class="btn btn-primary ms-auto" type="submit"><?= __('Entrar') ?></button>
    </div>
  </div>
</div>
<?= $this->Form->end(['data-type' => 'hidden']); ?>
<?php
// Um plugin pode acrescentar elements abaixo do formulário (ex.: um link de ajuda), listados em
// `Kaw.Login.elementos` (no bootstrap() dele).
foreach ((array)\Cake\Core\Configure::read('Kaw.Login.elementos', []) as $elemento) {
    echo $this->element($elemento);
}
?>
