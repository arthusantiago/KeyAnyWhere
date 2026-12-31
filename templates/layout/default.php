<?php
/**
 * @var \App\View\AppView $this
 * @var mixed $csrfToken
 * @var string $sessionTimeout
 */
?>
<!doctype html>
<html lang="<?= h(\App\I18n\Regional::atributoLang()) ?>">
<head>
	<title>KeyAnyWhere</title>
	<?= $this->Html->charset() ?>
	<?= $this->Html->meta('icon', 'favicon.ico') ?>
	<?=$this->Html->meta('csrfToken', $csrfToken);?>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="sessionTimeout" id="sessionTimeout" content="<?=$sessionTimeout?>">
	<?php
		echo $this->Html->css('bootstrap-icons.min');
		echo $this->Html->css('bootstrap.min');
		echo $this->Html->css('geral.css');
		echo $this->Html->css('responsivo.css');
		echo $this->fetch('css');
		echo $this->fetch('script-first-load');
	?>
</head>
<body>
	<div id="div-lateral">
		<div id="logo-kaw">
			<?=$this->Html->image('logo-kaw.png', ['url' => ['controller' => 'Pages', 'action' => 'home']]);?>
		</div>
		<nav id="menu-lateral">
			<?=$this->cell('CategoriasMenu::desktop')?>
		</nav>
	</div>
	<div class="container-fluid">
		<div id="menu-superior">
			<div class="row align-items-center" id="row-menu-superior">
				<div class="col-sm"></div>
				<div class="col-sm-3" id="col-btn-busca">
					<?=$this->element('buscaInput', ['inserirResultadoBusca' => 'ul-busca-geral'])?>
					<div class="div-resultado-busca">
						<ul class="ul-busca" id="ul-busca-geral"></ul>
					</div>
				</div>
				<div class="col-sm">
					<div id="logo-responsivo">
						<?=$this->Html->image('../favicon.ico', ['url' => ['controller' => 'Pages', 'action' => 'home']])?>
					</div>
					<div class="text-end" id="div-btn-opcoes-menu-superior">
						<?=$this->element('Diversos/btnOpcoes')?>
					</div>
				</div>
			</div>
		</div>
		<div id="corpo-conteudo">
			<div class="row">
				<div class="col-sm"></div>
				<div class="col-sm"><?=$this->Flash->render()?></div>
				<div class="col-sm"></div>
			</div>
			<div class="row">
				<div class="col-sm"></div>
				<div class="col-sm"><h6 class="text-white bg-danger text-center">DEMONSTRACAO</h6></div>
				<div class="col-sm"></div>
			</div>
			<?php // Avisos de plugins (Kaw.Layout.avisos: lista de elements), acima do conteúdo. ?>
			<?php foreach ((array)\Cake\Core\Configure::read('Kaw.Layout.avisos', []) as $aviso): ?>
				<?=$this->element($aviso)?>
			<?php endforeach; ?>
			<?=$this->fetch('content')?>
		</div>
		<?=$this->element('Diversos/btnFlutuante')?>
		<br><br><br>
	</div>
	<?php
		echo $this->element('buscaModal');
		echo $this->element('Users/sessaoExpirada');
		echo $this->element('textosJs');
		echo $this->Html->script('popper.min');
		echo $this->Html->script('bootstrap.min');
		echo $this->Html->script('easytimer.min');
		echo $this->Html->script('ferramentas.js');
		echo $this->Html->script('buscaConteudo.js');
		echo $this->fetch('script-last-load');
	?>
</body>
</html>