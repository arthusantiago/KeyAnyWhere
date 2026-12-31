<?php
/**
 * @var \App\View\AppView $this
 */
?>
<!doctype html>
<html lang="<?= h(\App\I18n\Regional::atributoLang()) ?>">
  <head>
    <title>KeyAnyWhere</title>
	  <?= $this->Html->charset() ?>
	  <?= $this->Html->meta('icon', 'favicon.ico') ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php
      echo $this->Html->css('bootstrap-icons.min');
      echo $this->Html->css('bootstrap.min');
      echo $this->Html->css('geral.css');
      echo $this->Html->css('responsivo.css');
      echo $this->fetch('meta');
    ?>
  </head>
  <body>
    <div class="container">
      <div class="row">
        <div class="col-sm"></div>
        <div class="col-sm"><?= $this->Flash->render()?></div>
        <div class="col-sm"></div>
      </div>
      <div class="row">
        <div class="col-sm"></div>
        <div class="col-sm"><h6 class="text-white bg-danger text-center">DEMONSTRACAO</h6></div>
        <div class="col-sm"></div>
      </div>
      <?= $this->fetch('content') ?>
      <br><br><br>
    </div>
    <?php
      echo $this->Html->script('bootstrap.min');
      echo $this->Html->script('ferramentas.js');
    ?>
  </body>
</html>
