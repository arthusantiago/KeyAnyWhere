<?php
/**
 * Layout dos e-mails do sistema. Sem imagens nem recursos externos: muitos programas de e-mail os
 * bloqueiam, e a abertura do e-mail não é rastreada.
 *
 * @var \App\View\AppView $this
 * @var string $assunto
 */
?>
<!DOCTYPE html>
<html lang="<?= h(str_replace('_', '-', \Cake\I18n\I18n::getLocale())) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($assunto) ?></title>
</head>
<body style="margin:0;padding:24px 12px;background-color:#f1f3f5;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.5;color:#212529;">
    <div style="max-width:560px;margin:0 auto;background-color:#ffffff;border-radius:6px;overflow:hidden;">
        <div style="padding:16px 24px;background-color:#343837;color:#ffffff;font-size:20px;font-weight:bold;">KeyAnyWhere</div>
        <div style="padding:24px;">
            <?= $this->fetch('content') ?>
        </div>
    </div>
</body>
</html>
