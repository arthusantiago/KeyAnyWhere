<?php
/**
 * Primeiro acesso pelo link do e-mail: segue para o mesmo endereço sem o token (ver
 * RecuperacaoSenhaController::guardarLink()).
 *
 * @var \App\View\AppView $this
 */
$url = $this->Url->build(['controller' => 'RecuperacaoSenha', 'action' => 'redefinir']);
$this->Html->meta(['http-equiv' => 'refresh', 'content' => '0;url=' . $url], null, ['block' => true]);
?>
<div class="text-center mt-5">
  <p><?= __('Abrindo a troca de senha...') ?></p>
  <a href="<?= h($url) ?>" class="btn btn-primary"><?= __('Continuar') ?></a>
</div>
