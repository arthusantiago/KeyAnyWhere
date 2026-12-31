<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Database\StatementInterface $error
 * @var string $message
 * @var string $url
 */
use App\Application;
use Cake\Error\Debugger;

// Traduzida antes do h(): o escape mudaria o texto procurado. As mensagens do CakePHP estão no domínio
// `cake` (resources/locales/<idioma>/cake.po); o que não está nele é procurado no `default`.
$mensagem = __d('cake', $message);
$this->assign('title', h($mensagem));

if (Application::isTheExecutionEnvironment(Application::DESENVOLVIMENTO)) :
    $this->layout = 'dev_error';
    $this->assign('title', $mensagem); // o dev_error já escapa o título
    $this->assign('templateName', 'error500.php');
    $this->start('file');
?>
    <?php if (!empty($error->queryString)) : ?>
        <p class="notice">
            <strong>SQL Query: </strong>
            <?= h($error->queryString) ?>
        </p>
    <?php endif; ?>
    <?php if (!empty($error->params)) : ?>
        <strong>SQL Query Params: </strong>
        <?php Debugger::dump($error->params) ?>
    <?php endif; ?>
    <?php if ($error instanceof Error) : ?>
        <?php $file = $error->getFile() ?>
        <?php $line = $error->getLine() ?>
        <strong>Error in: </strong>
        <?= $this->Html->link(sprintf('%s, line %s', Debugger::trimPath($file), $line), Debugger::editorUrl($file, $line)); ?>
    <?php endif; ?>
    <?php
        echo $this->element('auto_table_warning');
        $this->end();
endif;
?>

<h2><?=__('Erro interno do servidor')?></h2>
<p>
    <?=h($mensagem)?>
</p>
