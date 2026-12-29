<?php
/**
 * Segunda etapa da recuperação do administrador: o segundo fator no celular novo. O segredo mostrado só passa
 * a valer com o código certo.
 *
 * @var \App\View\AppView $this
 * @var array{svgQrCode: string, chave: string, codinome: string} $dados2fa
 */
?>
<div class="text-center mt-4">
  <h2><?= __('Cadastre o celular novo') ?></h2>
  <p>
    <?= __('Abra o aplicativo autenticador no celular novo, como o Google Authenticator, e escaneie o QR Code.') ?>
  </p>
  <?= $dados2fa['svgQrCode'] ?>
</div>

<?= $this->element('Users/dadosManuais2fa', ['chave' => $dados2fa['chave'], 'codinome' => $dados2fa['codinome']]) ?>

<?php
  echo $this->Form->create(null, ['url' => ['controller' => 'RecuperacaoAdministrador', 'action' => 'index']]);
  $this->Form->secure(['codigo']);
?>
<div class="row justify-content-center">
  <div class="col-sm-4 mb-3">
    <label for="codigo" class="form-label">
      <?= __('Digite o código de 6 números que aparece no aplicativo') ?>
    </label>
    <input type="text" class="form-control" id="codigo" name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="******" required autofocus>
  </div>
</div>
<div class="text-center">
  <button class="btn btn-primary" type="submit"><?= __('Cadastrar o celular') ?></button>
</div>
<?= $this->Form->end(['data-type' => 'hidden']); ?>
