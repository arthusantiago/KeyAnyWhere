<?php
/**
 * Primeiro acesso pelo link: segue para o mesmo endereço sem o token (ver
 * RecuperacaoAdministradorController::guardarLink()).
 *
 * @var \App\View\AppView $this
 */
$url = $this->Url->build(['controller' => 'RecuperacaoAdministrador', 'action' => 'index']);
$this->Html->meta(['http-equiv' => 'refresh', 'content' => '0;url=' . $url], null, ['block' => true]);
?>
<div class="text-center mt-5">
  <p><?= __('Abrindo a recuperação do acesso...') ?></p>
  <a href="<?= h($url) ?>" class="btn btn-primary"><?= __('Continuar') ?></a>
</div>
