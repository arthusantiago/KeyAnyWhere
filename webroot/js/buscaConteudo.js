/**
 * Texto exibido ao usuário, no idioma da instalação. Os textos são traduzidos no servidor e chegam nos
 * atributos data-* de templates/element/textosJs.php.
 *
 * @param string chave Exemplo: 'senhaCopiada', do atributo data-senha-copiada
 * @return string A própria chave, se o texto não existir.
 */
function textoJs(chave)
{
	return document.getElementById('textos-js')?.dataset[chave] ?? chave;
}

/**
 * Função responsavel por fazer todas as request ao servidor.
 *
 * @param url Pra onde será feita a requisição
 * @param parametros Objeto que contem todas as configurações para executar a request/response.
 * 		Tem a mesma função do 'options' do fetch()
 */
var factoryRequest = async function (url, parametros)
{
	let headersDefault = {
		'Content-Type': 'application/json; charset=utf-8',
		'Accept': 'application/json',
	};

	// Setando valores default
	if (parametros == undefined) {
		parametros = {'headers': headersDefault};
	} else {
		if (parametros.headers != undefined) {
			if (parametros.headers['Content-Type'] == undefined) {
				parametros.headers['Content-Type'] = headersDefault['Content-Type'];
			}

			if (parametros.headers['Accept'] == undefined) {
				parametros.headers['Accept'] = headersDefault['Accept'];
			}
		} else {
			parametros.headers = headersDefault;
		}
	}

	parametros.headers['X-CSRF-Token'] = document.getElementsByName('csrfToken').item([]).getAttribute('content');

	return fetch (
		url,
		{
			'method': parametros['method'] ?? 'POST',
			'headers': parametros.headers,
			'credentials': "same-origin",
			'body': parametros['body'] ?? null,
		}
	);
}

/**
 * Cria um <li><a>texto</a></li> via DOM (nunca innerHTML), para que o texto retornado
 * pelo servidor seja sempre inserido como texto puro, nunca interpretado como HTML.
 *
 * @param string texto Texto exibido no link
 * @param string|null href Se informado, define o destino do link
 * @return HTMLLIElement
 */
function criarItemListaBusca(texto, href)
{
	let item = document.createElement('li');
	let link = document.createElement('a');
	link.textContent = texto;
	if (href) {
		link.setAttribute('href', href);
	}
	item.appendChild(link);

	return item;
}

/**
 * Limpa o conteúdo de um elemento (via DOM, nunca innerHTML) e insere os itens informados.
 *
 * @param string idElemento
 * @param HTMLElement[] itens
 */
function substituirConteudoLista(idElemento, itens)
{
	let container = document.getElementById(idElemento);
	while (container.firstChild) {
		container.removeChild(container.firstChild);
	}
	itens.forEach(function (item) {
		container.appendChild(item);
	});
}

/**
 * Busca genérica que envia ao servidor o JSON e espera receber um JSON de retorno.
 * Atributos esperados no elemento HTML que acionou o manipulador:
 * 'data-busca-inserir-resultado' : ID do elemento HTML onde será inserido o resultado da busca
 * 'data-busca-url' : URL para onde será disparada a request
 *
 * @param Event event Evento que está acionando a function (manipulado)
 */
let paraExecutar;
function buscaGenerica(event)
{
	let inputOrigemBusca = event.target;
	let destinoHtmlRetorno = inputOrigemBusca.getAttribute('data-busca-inserir-resultado');
	let urlParaBusca = inputOrigemBusca.getAttribute('data-busca-url');
	let config = {
		'quantMinCaracter': 3,
		'tempoEspera': 2000 //milissegundos
	};

	if(inputOrigemBusca.value.length >= config.quantMinCaracter)
	{
		clearTimeout(paraExecutar);

		let chamadaAoServidor = function()
		{
			if (inputOrigemBusca.value.length >= config.quantMinCaracter)
			{
				let dadosParaRequest = JSON.stringify({
					stringBusca: inputOrigemBusca.value,
				});

				factoryRequest(
					urlParaBusca,
					{
						'body' : dadosParaRequest,
					}
				)
				.then((response) => {
					if (!response.ok) {
						throw new Error(response.status + ' - '+ response.statusText);
					}
					return response.json();
				})
				.then(function(resultado){
					if (!resultado.length) {
						substituirConteudoLista(destinoHtmlRetorno, [criarItemListaBusca(textoJs('buscaSemResultado'))]);

						return;
					}

					let itens = resultado.map(function (entrada) {
						return criarItemListaBusca(entrada.titulo, entrada.url);
					});
					substituirConteudoLista(destinoHtmlRetorno, itens);
				})
				.catch(function(error){
					alert(textoJs('erro') + '\n\n' + error.message);
				});
			}
		};

		paraExecutar = setTimeout(chamadaAoServidor, config.tempoEspera);
		substituirConteudoLista(destinoHtmlRetorno, [criarItemListaBusca(textoJs('buscando'))]);
	} else {
		substituirConteudoLista(
			destinoHtmlRetorno,
			[criarItemListaBusca(textoJs('buscaMinimoCaracteres').replace('%d', config.quantMinCaracter))],
		);
	}
}
/* Aplicando o manipulador de evento no elemento HTML*/
let inputsBuscas = document.querySelectorAll('.input-busca');
if (inputsBuscas) {
	inputsBuscas.forEach(function (currentValue, currentIndex, listObj) {
		currentValue.addEventListener('input', buscaGenerica);
	});
}


/**
 * Função que limpa o resultado da busca.
 *
 * @param Event event Evento que está acionando a function (manipulado)
 */
function removeResultadoBuscaGenerico(event) {
	let inputOrigemBusca = event.target;
	setTimeout(
		function () {
			let temp_element = document.getElementById(inputOrigemBusca.getAttribute('data-busca-inserir-resultado'));
			if (temp_element) {
				while (temp_element.childNodes[0] != null) {
					temp_element.removeChild(temp_element.childNodes[0]);
				}
			}
		},
		300
	);

	inputOrigemBusca.value = '';
}
/* Aplicando o manipulador de evento no elemento HTML*/
let removerResultBusca = document.querySelectorAll('.input-busca');
if (removerResultBusca) {
	removerResultBusca.forEach(function (currentValue, currentIndex, listObj) {
		currentValue.addEventListener('blur', removeResultadoBuscaGenerico);
	});
}


/**
 * Busca o QrCode do 2FA.
 *
 * @param Event event Evento que está acionando a function (manipulado)
 */
function obterQrCode2FA(event)
{
	let body = JSON.stringify({
		idUser: event.target.getAttribute('data-qrcode-user-id'),
		novoQrCode: event.target.getAttribute('data-qrcode-novo') ? true : false
	});

	let parametros = 		{
		'headers': {'Accept': 'application/json'},
		'body': body,
	};

	let urlParaBusca = window.location.origin + '/users/geraQrCode2fa/';

	factoryRequest(urlParaBusca, parametros)
	.then((response) => {
		if (!response.ok) {
			throw new Error(response.status + ' - '+ response.statusText);
		}
		return response.json();
	})
	.then(function (dados2FA) {
		let container = document.getElementById('imagemQrCode');

		while (container.firstChild) {
			container.removeChild(container.firstChild);
		}

		let img = document.createElement('img');
		img.src = dados2FA.qrCode;
		img.alt = textoJs('qrCode2fa');
		container.appendChild(img);

		// Dados para cadastro manual (textContent, nunca innerHTML)
		document.getElementById('chave2FA').textContent = dados2FA.chave;
		document.getElementById('codinome2FA').textContent = dados2FA.codinome;
		document.getElementById('dadosManuais2FA').classList.remove('d-none');
	})
	.catch(function (error) {
		alert(textoJs('erro') + '\n\n' + error.message);
	});
}
/* Aplicando o manipulador de evento no elemento HTML*/
document
	.querySelectorAll(".btn-gerar-qrcode")
	.forEach(function (currentValue, currentIndex, listObj) {
		currentValue.addEventListener("click", obterQrCode2FA);
	});


/**
 * Faz uma chamada ao servidor para verificar se a senha é insegura.
 *
 * @param Event event Evento que está acionando a function (manipulado)
 * @return void
 */
function estaComprometida(event, inputName)
{
	let input = event.target;

	if (!input.value) {
		return;
	}

	let body = JSON.stringify({"password" : input.value});
	let url = window.location.origin + '/entradas/senha-insegura/';

	factoryRequest(url, {'body':body})
	.then(function(response){
		if (!response.ok) {
			throw new Error(response.status + ' - '+ response.statusText);
		}
		return response.json();
	})
	.then(function (dadoRetornado) {
		let strClass = input.getAttribute('class');
		if (dadoRetornado.localizado) {
			strClass = strClass + ' is-invalid';
		} else {
			strClass = strClass.replace(/is-invalid/g, "");
		}
		input.setAttribute('class', strClass);
		input.style.backgroundImage = 'none';
	})
	.catch(function (error) {
		alert(textoJs('erro') + '\n\n' + error.message);
	});
}
/* Aplicando o manipulador de evento no elemento HTML*/
document
	.querySelectorAll(".pwd")
	.forEach(function (currentValue, currentIndex, listObj) {
		currentValue.addEventListener("change", estaComprometida);
	});


/**
 * Troca o ícone do botão por um spinner (padrão "Buttons" dos spinners do Bootstrap) e desabilita o
 * botão enquanto o dado é buscado e copiado.
 *
 * @param HTMLButtonElement button
 * @return function Restaura o ícone e reabilita o botão.
 */
let mostrarCarregando = function (button) {
	const icone = button.querySelector('i.bi');
	const spinner = document.createElement('span');
	spinner.className = 'spinner-border spinner-border-sm me-1';
	spinner.setAttribute('aria-hidden', 'true');

	if (icone) {
		icone.classList.add('d-none');
		icone.before(spinner);
	} else {
		button.prepend(spinner);
	}
	button.disabled = true;
	button.setAttribute('aria-busy', 'true');

	return function () {
		spinner.remove();
		if (icone) {
			icone.classList.remove('d-none');
		}
		button.disabled = false;
		button.removeAttribute('aria-busy');
	};
}

/**
 * Function responsible for searching for user/password information and writing it to the clipboard.
 * Also displays the copy tooltip.
 *
 * @param Event that is triggering the function (handled)
 */
let findUserPass = async function (event) {
    const button = event.target.closest('.btn-clipboard');
    if (!button || button.disabled) {
        return;
    }
    const restaurarBotao = mostrarCarregando(button);

    let body = {
        'type': button.getAttribute('data-clipboard-tipo'),
        'id': button.getAttribute('data-clipboard-entrada-id')
    };

    let urlParaBusca = window.location.origin + '/entradas/clipboard/';

    try {
        // Verificando se clipboard está disponivel no navegador
        if (navigator.clipboard && navigator.clipboard.writeText)
		{
			const buscaDados = new Promise(async (resolve, reject) => {
				try {
					const response = await factoryRequest(urlParaBusca, {'body': JSON.stringify(body)});

					if (response.status === 422) {
						// O servidor não conseguiu descriptografar o dado e manda a mensagem pronta.
						const ilegivel = new Error((await response.json()).mensagem);
						ilegivel.name = 'DadoIlegivel';
						throw ilegivel;
					}

					if (!response.ok) {
						throw new Error(`${response.status} - ${response.statusText}`);
					}

					const dadoRetornado = await response.json();
					const text = dadoRetornado.data;

					if (!text) {
						// A entrada não tem esse dado cadastrado (o servidor devolve uma string vazia).
						const vazio = new Error(body.type == 'user'
							? textoJs('usuarioNaoCadastrado')
							: textoJs('senhaNaoCadastrada'));
						vazio.name = 'DadoNaoCadastrado';
						throw vazio;
					}

					resolve(text);
				} catch (error) {
					reject(error);
				}
			});

			const clipboardItem = new ClipboardItem({'text/plain': buscaDados});
			try {
				await navigator.clipboard.write([clipboardItem]);
			} catch (erroClipboard) {
				// Quando a busca falha, o navegador troca o motivo por um DOMException genérico
				// ("Data provided to an operation does not meet requirements"): usa o motivo real.
				throw await buscaDados.then(() => erroClipboard, (motivo) => motivo);
			}
			// O dado já está na área de transferência: volta o ícone antes do tooltip.
			restaurarBotao();

			let tooltip = new bootstrap.Tooltip(
				button,
				{
					'trigger': 'manual',
					'title': body.type == 'user' ? textoJs('usuarioCopiado') : textoJs('senhaCopiada'),
				}
			);
			tooltip.show();

			setTimeout(() => {
				tooltip.hide();
				setTimeout(() => {tooltip.dispose();}, 300);
			}, 2000);

        } else {
			alert(
				textoJs('copiaNaoSuportada')
				+ '\n\n' + textoJs('copiaNaoPermitida')
				+ '\n\n' + textoJs('copiaSolucao')
			);
        }
    } catch (error) {
		restaurarBotao();
		if (error.name === 'DadoNaoCadastrado' || error.name === 'DadoIlegivel') {
			alert(error.message);
			return;
		}
		console.error(error);
		alert(
			textoJs('copiaErro')
			+ '\n\n' + textoJs('copiaSolucao')
			+ '\n\n' + textoJs('detalhesTecnicos') + ': ' + error.message
		);
    } finally {
		// Em erro (ou navegador sem suporte) o ícone também volta; chamar de novo não tem efeito.
		restaurarBotao();
    }
}
/* Aplicando o manipulador de evento no elemento HTML*/
document
	.querySelectorAll(".btn-clipboard")
	.forEach(function (currentValue, currentIndex, listObj) {
		currentValue.addEventListener("click", findUserPass);
	});
