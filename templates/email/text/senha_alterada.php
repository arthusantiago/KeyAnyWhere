<?php
/**
 * @var \App\View\AppView $this
 * @var string $nome
 */
echo implode("\n\n", [
    __('Olá, {0}.', $nome),
    __('A senha da sua conta no KeyAnyWhere foi alterada pela recuperação de senha, e todas as suas sessões foram encerradas.'),
    __('Se não foi você, avise o administrador do sistema agora mesmo.'),
]) . "\n";
