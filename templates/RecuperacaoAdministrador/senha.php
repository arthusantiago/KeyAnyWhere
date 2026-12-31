<?php
/**
 * Primeira etapa da recuperação do administrador: a senha atual ou, se o link permite, uma nova. O token do
 * link já está na sessão: não aparece no endereço nem no formulário.
 *
 * @var \App\View\AppView $this
 * @var bool $permiteNovaSenha
 * @var bool $recuperacaoSenhaDisponivel
 */
  echo $this->Form->create(null, ['url' => ['controller' => 'RecuperacaoAdministrador', 'action' => 'index']]);
  $this->Form->secure(['password']);
?>
<div id="div-login-externa">
  <div id="div-login-interna">
    <div id="div-logo" class="mb-4">
      <?= $this->Html->image('logo-kaw.png', ['id' => 'login-logo-kaw']) ?>
    </div>
    <div class="mb-3 elementoInterno text-light">
      <?= $permiteNovaSenha
        ? __('Crie uma senha nova. Ela passa a valer depois que você cadastrar o celular novo, na próxima etapa.')
        : __('Para cadastrar o celular novo, digite a sua senha do KeyAnyWhere.') ?>
    </div>
    <div class="mb-3 elementoInterno">
      <label for="password" class="form-label text-light"><?= $permiteNovaSenha ? __('Nova senha') : __('Senha') ?></label>
      <div class="input-group">
        <input type="password" class="form-control" id="password" name="password" autocomplete="<?= $permiteNovaSenha ? 'new-password' : 'current-password' ?>" placeholder="************"<?= $permiteNovaSenha ? ' minlength="12" maxlength="255"' : '' ?> required autofocus>
        <div class="btn-group">
          <button type="button" class="btn btn-secondary btn-revelar" data-revelar="password">
              <i class="bi bi-eye" aria-hidden="true" title="<?= __('Revelar') ?>" data-revelar="password"></i>
          </button>
        </div>
      </div>
    </div>
    <?php if ($permiteNovaSenha): ?>
    <div class="mb-3 elementoInterno text-light">
      <?= __('A senha criada precisa atender todos os requisitos abaixo') ?>:
      <ul class="mb-0">
        <li><?= __('No mínimo 12 caracteres') ?></li>
        <li><?= __('Precisa conter letras, números e caracteres especiais como') ?>: !@#$%^&amp;*()-_=+</li>
      </ul>
    </div>
    <?php endif; ?>
    <div class="mb-3 elementoInterno d-flex align-items-center">
      <?php if (!$permiteNovaSenha && $recuperacaoSenhaDisponivel): ?>
        <?= $this->Html->link(
          __('Esqueci minha senha'),
          ['controller' => 'RecuperacaoSenha', 'action' => 'solicitar'],
          ['class' => 'text-light'],
        ) ?>
      <?php endif; ?>
      <button class="btn btn-primary ms-auto" type="submit"><?= __('Continuar') ?></button>
    </div>
  </div>
</div>
<?= $this->Form->end(['data-type' => 'hidden']); ?>
