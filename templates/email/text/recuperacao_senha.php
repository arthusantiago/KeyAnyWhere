<?php
/**
 * @var \App\View\AppView $this
 * @var string $nome
 * @var string $link
 */
echo implode("\n\n", [
    __('Olá, {0}.', $nome),
    __('Recebemos um pedido para criar uma nova senha para a sua conta no KeyAnyWhere.'),
    __('Para criar a nova senha, abra este endereço no navegador:') . "\n" . $link,
    __('O link vale por 1 hora e só pode ser usado uma vez. O login continua pedindo o código do segundo fator.'),
    __('Se você não fez este pedido, ignore este e-mail: sua senha continua a mesma.'),
]) . "\n";
