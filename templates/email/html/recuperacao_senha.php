<?php
/**
 * @var \App\View\AppView $this
 * @var string $nome
 * @var string $link
 */
?>
<p style="margin-top:0;"><?= __('Olá, {0}.', h($nome)) ?></p>
<p><?= __('Recebemos um pedido para criar uma nova senha para a sua conta no KeyAnyWhere.') ?></p>
<p style="margin:24px 0;">
    <a href="<?= h($link) ?>" style="display:inline-block;padding:12px 24px;background-color:#03719c;color:#ffffff;text-decoration:none;border-radius:4px;"><?= __('Criar nova senha') ?></a>
</p>
<p><?= __('Se o botão não funcionar, copie este endereço e cole no navegador:') ?></p>
<p style="font-size:13px;word-break:break-all;"><?= h($link) ?></p>
<p><?= __('O link vale por 1 hora e só pode ser usado uma vez. O login continua pedindo o código do segundo fator.') ?></p>
<p style="margin-bottom:0;"><?= __('Se você não fez este pedido, ignore este e-mail: sua senha continua a mesma.') ?></p>
