<?php
/**
 * Textos exibidos pelos arquivos JavaScript, já no idioma da instalação, em atributos `data-*`. O JS lê
 * com `textoJs('<chave>')` (webroot/js/buscaConteudo.js), pelo `dataset`: `data-senha-copiada` é a chave
 * `senhaCopiada`. Um texto novo no JS entra aqui, nunca fixo lá.
 *
 * @var \App\View\AppView $this
 */
$textos = [
    'data-erro' => __('Ocorreu um erro'),
    'data-busca-sem-resultado' => __('Não localizado'),
    'data-buscando' => __('Buscando...'),
    // %d: a quantidade, que o JS conhece
    'data-busca-minimo-caracteres' => __('Digite no mínimo {0} caracteres', '%d'),
    'data-qr-code2fa' => __('QR Code do segundo fator de autenticação'),
    'data-usuario-nao-cadastrado' => __('Esta entrada não tem usuário cadastrado.'),
    'data-senha-nao-cadastrada' => __('Esta entrada não tem senha cadastrada.'),
    'data-usuario-copiado' => __('Usuário copiado'),
    'data-senha-copiada' => __('Senha copiada'),
    'data-copia-nao-suportada' => __('Funcionalidade não suportada'),
    'data-copia-nao-permitida' => __('Seu navegador não permite cópia automática para área de transferência.'),
    'data-copia-erro' => __('Erro ao copiar para área de transferência.'),
    'data-copia-solucao' => __('Solução: navegue até a entrada desejada e copie o conteúdo usando Ctrl+C.'),
    'data-detalhes-tecnicos' => __('Detalhes técnicos'),
];
?>
<?= $this->Html->tag('div', '', ['id' => 'textos-js', 'hidden' => true] + $textos) ?>
