/*
 * Gerador de senha. Usa crypto.getRandomValues() (gerador criptograficamente seguro do navegador),
 * nunca Math.random(), que é previsível e não serve para senha.
 */
const CLASSES_CARACTERES = [
    "ABCDEFGHIJKLMNOPQRSTUVWXYZ",
    "abcdefghijklmnopqrstuvwxyz",
    "0123456789",
    "!@#$%^&*()_+=-.,/~][{}:",
];
const ALFABETO = CLASSES_CARACTERES.join("");

/**
 * Inteiro aleatório e uniforme em [0, limite).
 *
 * Descarta os sorteios acima do maior múltiplo de `limite` (amostragem por rejeição): o resto da
 * divisão de um número de 32 bits favoreceria os primeiros valores.
 *
 * @param {number} limite Quantidade de valores possíveis (> 0).
 * @return {number}
 */
function inteiroAleatorio(limite) {
    const teto = Math.floor(0x100000000 / limite) * limite;
    const sorteio = new Uint32Array(1);
    do {
        crypto.getRandomValues(sorteio);
    } while (sorteio[0] >= teto);

    return sorteio[0] % limite;
}

/**
 * Senha com `tamanho` caracteres sorteados de forma uniforme no alfabeto inteiro, com pelo menos um
 * caractere de cada classe (maiúscula, minúscula, dígito e símbolo). Uma senha sem alguma classe é
 * descartada e sorteada de novo, o que mantém a distribuição uniforme entre as senhas válidas.
 *
 * @param {number} tamanho Quantidade de caracteres (>= 4).
 * @return {string}
 */
function geraSenha(tamanho) {
    let senha;
    do {
        senha = "";
        for (let i = 0; i < tamanho; i++) {
            senha += ALFABETO[inteiroAleatorio(ALFABETO.length)];
        }
    } while (!CLASSES_CARACTERES.every((classe) => [...senha].some((c) => classe.includes(c))));

    return senha;
}

/**
 * Gera a senha e exibe em um input
 *
 * @param Event event Evento que está acionando a function (manipulado)
 * @return	void
 */
function generatePassword(event) {
    const tamanho = parseInt(document.getElementById('tamanho').value, 10);

    document.getElementById('senhaGerada').value = geraSenha(tamanho);
}
/* Aplicando o manipulador de evento nos elementos HTML*/
document
    .getElementById('tamanho')
    .addEventListener("change", generatePassword);
document
    .getElementById('btn-gerador-senha')
    .addEventListener("click", generatePassword);


/**
 * Pega a senha gerada e atribui ao campo de password
 *
 * @param Event event Evento que está acionando a function (manipulado)
 * @return	void
 */
function aplicaSenha(event) {
    document.getElementById('password').value = document.getElementById('senhaGerada').value;
    document.getElementById('password').dispatchEvent(new Event('change'));
}
/* Aplicando o manipulador de evento no elemento HTML*/
document
    .getElementById('btn-aplica-senha')
    .addEventListener("click", aplicaSenha);
