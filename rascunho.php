<?php header('Content-Type: text/html; charset=utf-8'); ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<link rel="stylesheet" href="assets/bootstrap-icons.css">
<title>Rascunho NFS-e</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: Arial, sans-serif; font-size: 14px; background: #f0f0f0; }
header { background: #2c3e50; color: #fff; padding: 12px 20px; }
header h1 { font-size: 18px; }
nav a { color: #aed6f1; margin-right: 16px; text-decoration: none; font-size: 13px; }
.container { max-width: 1000px; margin: 20px auto; padding: 0 10px; }
.card { background: #fff; border: 1px solid #ccc; padding: 16px; margin-bottom: 16px; }
.card h2 { font-size: 15px; border-bottom: 2px solid #2c3e50; padding-bottom: 6px; margin-bottom: 12px; color: #2c3e50; }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.grid3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; }
.campo { margin-bottom: 4px; }
.campo label { display: block; font-size: 12px; color: #555; margin-bottom: 2px; }
.campo input, .campo select, .campo textarea { width: 100%; padding: 6px 8px; border: 1px solid #ccc; font-size: 13px; }
.campo textarea { height: 90px; resize: vertical; }
.campo.erro input, .campo.erro select, .campo.erro textarea { border-color: #e74c3c; background: #fff5f5; }
.campo .msg-erro { color: #e74c3c; font-size: 11px; margin-top: 2px; }
table.itens { width: 100%; border-collapse: collapse; margin-top: 8px; }
table.itens th { background: #ecf0f1; padding: 6px 8px; font-size: 12px; text-align: left; }
table.itens td { padding: 5px 8px; border-bottom: 1px solid #eee; font-size: 12px; }
.itens input { width:100%; padding:6px; border:1px solid #bbb; font-size:12px; }
.itens .col-req { width:110px; }
.itens .col-num { width:105px; }
.itens .col-total { width:105px; white-space:nowrap; }
.itens .col-acao { width:54px; text-align:center; }
.btn-item { padding:6px 9px; border-radius:3px; background:#c0392b; color:#fff; }
.btn-adicionar { margin-top:10px; padding:7px 12px; border-radius:3px; background:#2c3e50; color:#fff; }
.itens-ajuda { color:#555; font-size:12px; margin-bottom:8px; }
.acoes { display: flex; gap: 8px; margin-top: 16px; align-items:center; flex-wrap:wrap; }
button { font-size: 14px; cursor: pointer; border: none; font-family:Arial,sans-serif; }
.btn-acao { display:inline-flex; align-items:center; justify-content:center; min-width:42px; height:34px; padding:0 12px; border:0; border-radius:3px; color:#fff; text-decoration:none; font-size:17px; line-height:1; cursor:pointer; vertical-align:middle; white-space:nowrap; }
.btn-acao:hover { filter:brightness(.92); }
.btn-emitir   { background: #27ae60; color: #fff; }
.btn-emitir:hover  { background: #1e8449; }
.btn-salvar   { background: #2980b9; color: #fff; }
.btn-salvar:hover { background: #1f618d; }
button:disabled { opacity: .6; cursor: not-allowed; }
.btn-cancelar { background: #e74c3c; color: #fff; }
a.btn-voltar  { background: #7f8c8d; }
.alerta { padding: 12px 16px; margin-bottom: 12px; border-radius: 3px; font-size: 13px; }
.alerta-sucesso { background: #d5f5e3; border: 1px solid #27ae60; color: #1e8449; }
.alerta-erro    { background: #fadbd8; border: 1px solid #e74c3c; color: #922b21; }
#emitente-box { background: #eaf2f8; border: 1px solid #2980b9; padding: 12px; }
#emitente-box select { font-size: 15px; padding: 8px; font-weight: bold; }
#div-cancelar { display: none; margin-top: 16px; padding: 14px; background: #fff8e1; border: 1px solid #f39c12; }
#div-cancelar textarea { width: 100%; height: 60px; padding: 6px; font-size: 13px; }
#loading { display: none; color: #555; }
</style>
</head>
<body>
<header>
  <h1>Rascunho da NFS-e</h1>
  <nav style="margin-top:6px">
    <a href="index.php">&larr; Voltar para lista</a>
    <a href="historico.php">Historico</a>
    <a href="fila_contas_receber.php">Fila Contas a Receber</a>
  </nav>
</header>

<div class="container">
  <div id="alerta-container"></div>
  <div id="loading">Carregando dados do relatorio...</div>

  <div id="conteudo" style="display:none">

    <div class="card">
      <h2 id="titulo-rel">Relatorio #</h2>
      <div class="grid3">
        <div><label>Empresa (cliente)</label><strong id="info-empresa"></strong></div>
        <div><label>Competencia</label><strong id="info-comp"></strong></div>
        <div><label>Valor Total</label><strong id="info-total"></strong></div>
      </div>
      <div style="margin-top:10px" id="status-nfse"></div>
    </div>

    <!-- Empresa emissora -->
    <div class="card" id="emitente-box">
      <h2 style="border-color:#2980b9;color:#1a5276">Empresa Emissora (quem emite a nota)</h2>
      <div class="campo" style="max-width:420px">
        <label>Empresa que vai emitir esta NFS-e *</label>
        <select id="emitente" onchange="aplicarEmitente(this.value)"></select>
      </div>
      <div id="emitente-auto-info" style="font-size:12px;color:#1a5276;margin-top:6px"></div>
    </div>

    <!-- Itens -->
    <div class="card">
      <h2>Servicos do Relatorio</h2>
      <div class="itens-ajuda" id="itens-ajuda"></div>
      <table class="itens">
        <thead><tr><th class="col-req">Requisicao</th><th>Servico</th><th class="col-num">Qtd</th><th class="col-num">Preco unitario</th><th class="col-total">Total</th><th class="col-acao" id="itens-acoes-titulo">Acao</th></tr></thead>
        <tbody id="itens-body"></tbody>
        <tfoot><tr><td colspan="4" style="text-align:right;font-weight:bold;padding:8px">TOTAL</td><td id="itens-total" style="font-weight:bold"></td><td></td></tr></tfoot>
      </table>
      <button type="button" class="btn-adicionar" id="btn-adicionar-item" onclick="adicionarItemServico()">+ Adicionar servico</button>
    </div>

    <!-- Prestador -->
    <div class="card">
      <h2>Prestador (Emissor)</h2>
      <div class="grid3">
        <div class="campo" id="c-prestador-cnpj"><label>CNPJ *</label><input type="text" id="prestador-cnpj" maxlength="14" readonly><span class="msg-erro"></span></div>
        <div class="campo" id="c-prestador-im"><label>Inscricao Municipal *</label><input type="text" id="prestador-im" readonly><span class="msg-erro"></span></div>
        <div class="campo" id="c-prestador-muni"><label>Codigo IBGE Municipio *</label><input type="text" id="prestador-muni" maxlength="7"><span class="msg-erro"></span></div>
      </div>
      <small style="color:#777">CNPJ e IM vem do cadastro do emissor. Se o IBGE estiver vazio, preencha o codigo do municipio do emissor em config/emitentes.php.</small>
    </div>

    <!-- Tomador -->
    <div class="card">
      <h2>Tomador (Cliente)</h2>
      <div class="grid2">
        <div class="campo" id="c-tomador-cnpj"><label>CNPJ / CPF *</label><input type="text" id="tomador-cnpj" maxlength="14"><span class="msg-erro"></span></div>
        <div class="campo" id="c-tomador-razao"><label>Razao Social *</label><input type="text" id="tomador-razao"><span class="msg-erro"></span></div>
      </div>
      <div class="grid3" style="margin-top:10px">
        <div class="campo" id="c-end-logradouro"><label>Logradouro *</label><input type="text" id="end-logradouro"><span class="msg-erro"></span></div>
        <div class="campo" id="c-end-numero"><label>Numero *</label><input type="text" id="end-numero"><span class="msg-erro"></span></div>
        <div class="campo" id="c-end-complemento"><label>Complemento</label><input type="text" id="end-complemento"><span class="msg-erro"></span></div>
        <div class="campo" id="c-end-bairro"><label>Bairro *</label><input type="text" id="end-bairro"><span class="msg-erro"></span></div>
        <div class="campo" id="c-end-cep"><label>CEP *</label><input type="text" id="end-cep" maxlength="8" onblur="buscarIbge(this.value)"><span class="msg-erro"></span></div>
        <div class="campo" id="c-end-muni"><label>Codigo IBGE Municipio *</label><input type="text" id="end-muni" maxlength="7" placeholder="Auto pelo CEP"><span class="msg-erro"></span></div>
        <div class="campo" id="c-end-uf"><label>UF *</label><input type="text" id="end-uf" maxlength="2"><span class="msg-erro"></span></div>
      </div>
    </div>

    <!-- Servico -->
    <div class="card">
      <h2>Dados Fiscais do Servico</h2>
      <div id="aviso-fiscal"></div>
      <div class="grid3">
        <div class="campo" id="c-valor"><label>Valor Total calculado (R$) *</label><input type="number" id="valor-servicos" step="0.01" min="0" readonly><span class="msg-erro"></span></div>
        <div class="campo" id="c-aliquota"><label>Aliquota ISS (%) *</label><input type="number" id="aliquota" step="0.0001" min="0" max="10"><span class="msg-erro"></span></div>
        <div class="campo" id="c-issqn-apurado"><label>ISSQN Apurado (R$)</label><input type="number" id="issqn-apurado" step="0.01" min="0" placeholder="0.00"></div>
        <div class="campo" id="c-item-lc"><label>Item LC 116 *</label><input type="text" id="item-lc" placeholder="Ex: 11.04"><span class="msg-erro"></span></div>
        <div class="campo" id="c-cod-nac"><label>Cod. Tributacao Nacional (cTribNac) *</label><input type="text" id="cod-nac" maxlength="6" placeholder="Ex: 110401"><span class="msg-erro"></span></div>
        <div class="campo" id="c-cod-trib"><label>Cod. Tributacao Municipal (DEISS)</label><input type="text" id="cod-trib" placeholder="Ex: 1104"></div>
        <div class="campo" id="c-municipio-incidencia"><label>Municipio Incidencia ISSQN</label><select id="municipio-incidencia-opcao"><option value="prestador">Prestador</option><option value="tomador">Tomador</option><option value="manual">Manual</option></select></div>
        <div class="campo" id="c-codigo-municipio-prestacao"><label>Cod. Municipio Incidencia (IBGE)</label><input type="text" id="codigo-municipio-prestacao" maxlength="7" placeholder="Ex: 3509502"></div>
        <div class="campo" id="c-nbs"><label>Codigo NBS</label><input type="text" id="nbs" placeholder="Ex: 106029000"></div>
        <div class="campo" id="c-iss-retido"><label>ISS Retido pelo tomador?</label><select id="iss-retido"><option value="false">Nao retido</option><option value="true">Retido</option></select></div>
        <div class="campo" id="c-pis-cofins-cst"><label>CST PIS/COFINS</label><input type="text" id="pis-cofins-cst" maxlength="2" value="00"></div>
        <div class="campo" id="c-tipo-retencao-pis-cofins"><label>Descricao Contrib. Sociais - Retidas</label><select id="tipo-retencao-pis-cofins"><option value="0">0 - PIS/COFINS/CSLL Nao Retidos</option><option value="1">1 - PIS/COFINS Retidos</option><option value="2">2 - PIS/COFINS Nao Retidos</option><option value="3">3 - PIS/COFINS/CSLL Retidos</option></select></div>
        <div class="campo" id="c-valor-irrf"><label>Valor IRRF Retido (R$)</label><input type="number" id="valor-irrf" step="0.01" min="0" value="0.00"></div>
        <div class="campo" id="c-valor-csll"><label>Valor PIS/COFINS/CSLL Retido (R$)</label><input type="number" id="valor-csll" step="0.01" min="0" value="0.00"></div>
        <div class="campo" id="c-valor-cp"><label>Contribuicao Previdenciaria - Retida (R$)</label><input type="number" id="valor-cp" step="0.01" min="0" value="0.00"></div>
        <div class="campo" id="c-cnae"><label>CNAE (opcional)</label><input type="text" id="cnae"></div>
        <div class="campo" id="c-natureza"><label>Natureza da Operacao</label><select id="natureza"><option value="1">1 - No municipio</option><option value="2">2 - Fora do municipio</option><option value="3">3 - Isencao</option></select></div>
        <div class="campo" id="c-vencimento"><label>Data de Vencimento</label><input type="date" id="vencimento"></div>
        <div class="campo" id="c-finalidade-emissao"><label>Finalidade da Emissao</label><select id="finalidade-emissao"><option value="0">0 - NFS-e regular</option><option value="1">1 - NFS-e de ajuste</option></select></div>
        <div class="campo" id="c-consumidor-final"><label>Consumidor Final?</label><select id="consumidor-final"><option value="0">0 - Nao</option><option value="1">1 - Sim</option></select></div>
        <div class="campo" id="c-codigo-indicador-operacao"><label>Codigo Indicador de Operacao</label><select id="codigo-indicador-operacao"><option value="030101">030101 - Prestacao realizada no estabelecimento do fornecedor</option><option value="030102">030102 - No endereco do adquirente (cliente) - Unicamp mao de obra</option></select></div>
        <div class="campo" id="c-indicador-destinatario"><label>Indicador Destinatario</label><select id="indicador-destinatario"><option value="0">0 - Tomador</option><option value="1">1 - Intermediario</option></select></div>
        <div class="campo" id="c-ibs-cbs-cst"><label>CST IBS/CBS</label><input type="text" id="ibs-cbs-cst" maxlength="3" value="000" placeholder="Ex: 000"></div>
        <div class="campo" id="c-ibs-cbs-class"><label>cClassTrib IBS/CBS</label><input type="text" id="ibs-cbs-class" maxlength="6" value="000001" placeholder="Ex: 000001"></div>
      </div>
      <small style="color:#777">Padrao DANFSe v2.0/Reforma Tributaria: CST 000, cClassTrib 000001, IBS 0,10% e CBS 0,90% aplicados pelo Ambiente Nacional.</small>
      <div class="campo" id="c-discriminacao" style="margin-top:10px">
        <label>Discriminacao dos Servicos *</label>
        <textarea id="discriminacao" maxlength="2000"></textarea>
        <span class="msg-erro"></span>
      </div>
    </div>

    <div class="acoes">
      <button class="btn-acao btn-emitir" id="btn-emitir" onclick="emitir()" title="Emitir NFS-e" aria-label="Emitir NFS-e"><i class="bi bi-send-check"></i></button>
      <button class="btn-acao btn-salvar" id="btn-salvar" onclick="salvarRascunho()" title="Salvar rascunho" aria-label="Salvar rascunho"><i class="bi bi-floppy"></i></button>
      <a class="btn-acao btn-voltar" href="index.php" title="Voltar para listagem" aria-label="Voltar para listagem"><i class="bi bi-arrow-left"></i></a>
      <button class="btn-acao btn-cancelar" onclick="toggleCancelar()" id="btn-cancelar-nota" style="display:none" title="Cancelar nota" aria-label="Cancelar nota"><i class="bi bi-x-lg"></i></button>
    </div>

    <div id="div-cancelar">
      <strong>Cancelamento</strong><br><br>
      <label>Justificativa (15 a 255 caracteres):</label>
      <textarea id="justificativa-cancelar" maxlength="255"></textarea>
      <div id="cont-justificativa" style="font-size:11px;color:#777;margin:4px 0">0/255</div>
      <button class="btn-acao btn-cancelar" onclick="cancelar()" style="margin-top:8px" title="Confirmar cancelamento" aria-label="Confirmar cancelamento"><i class="bi bi-check-lg"></i></button>
      <button class="btn-acao btn-voltar" onclick="toggleCancelar()" style="margin-top:8px;margin-left:8px" title="Fechar cancelamento" aria-label="Fechar cancelamento"><i class="bi bi-arrow-left"></i></button>
    </div>

  </div>
</div>

<script>
const ID = <?= isset($_GET['id']) ? (int)$_GET['id'] : 0 ?>;
let REF  = '';
let NFSE = null;
let EMITENTES = {};   // codigo -> dados publicos do emitente
let UNICAMP_TEMPORARIO = false;
let ITENS_EDITAVEIS = false;

function alerta(msg, tipo) {
  document.getElementById('alerta-container').innerHTML = `<div class="alerta alerta-${tipo}">${msg}</div>`;
  window.scrollTo(0, 0);
}
function set(id, val) { const el = document.getElementById(id); if (el) el.value = (val===null||val===undefined)?'':val; }
function valorMoeda(v) { return (Math.round((parseFloat(v || 0) + Number.EPSILON) * 100) / 100).toFixed(2); }

function escaparHtml(valor) {
  return String(valor === null || valor === undefined ? '' : valor)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

function renderizarItens(itens) {
  const ib = document.getElementById('itens-body');
  ib.innerHTML = '';
  (itens || []).forEach(it => adicionarItemServico(it, false));
  document.getElementById('btn-adicionar-item').style.display = ITENS_EDITAVEIS ? 'inline-block' : 'none';
  document.getElementById('itens-acoes-titulo').style.display = ITENS_EDITAVEIS ? 'table-cell' : 'none';
  document.getElementById('itens-ajuda').textContent = ITENS_EDITAVEIS
    ? 'Edite os servicos, quantidades e precos. O total e a discriminacao fiscal serao recalculados automaticamente.'
    : 'Os itens ficam bloqueados depois que a nota e enviada.';
  recalcularItensServico(false);
}

function adicionarItemServico(item, recalcular) {
  if (!ITENS_EDITAVEIS && item === undefined) return;
  item = item || { requisicao:'Manual', servico:'', quantidade:1, preco:0, total:0 };
  const tr = document.createElement('tr');
  tr.className = 'item-servico';
  if (ITENS_EDITAVEIS) {
    tr.innerHTML = `
      <td><input class="item-requisicao" type="text" maxlength="100" value="${escaparHtml(item.requisicao || '')}" aria-label="Requisicao"></td>
      <td><input class="item-nome" type="text" maxlength="500" value="${escaparHtml(item.servico || '')}" aria-label="Nome do servico"></td>
      <td><input class="item-quantidade" type="number" min="0.0001" max="999999999" step="0.0001" value="${escaparHtml(item.quantidade || 1)}" aria-label="Quantidade"></td>
      <td><input class="item-preco" type="number" min="0" max="999999999" step="0.01" value="${valorMoeda(item.preco || 0)}" aria-label="Preco unitario"></td>
      <td class="item-total">R$ ${valorMoeda(item.total || 0).replace('.', ',')}</td>
      <td class="col-acao"><button type="button" class="btn-item" onclick="removerItemServico(this)" title="Remover servico">&times;</button></td>`;
  } else {
    tr.innerHTML = `<td>${escaparHtml(item.requisicao || '-')}</td><td>${escaparHtml(item.servico || '-')}</td>
      <td>${escaparHtml(item.quantidade || 0)}</td><td>R$ ${valorMoeda(item.preco || 0).replace('.', ',')}</td>
      <td class="item-total">R$ ${valorMoeda(item.total || 0).replace('.', ',')}</td><td style="display:none"></td>`;
  }
  document.getElementById('itens-body').appendChild(tr);
  if (recalcular !== false) recalcularItensServico(true);
  if (ITENS_EDITAVEIS && !item.servico) tr.querySelector('.item-nome').focus();
}

function removerItemServico(botao) {
  const linhas = document.querySelectorAll('#itens-body tr.item-servico');
  if (linhas.length <= 1) { alerta('O rascunho precisa ter pelo menos um servico.', 'erro'); return; }
  botao.closest('tr').remove();
  recalcularItensServico(true);
}

function coletarItensServico() {
  return Array.from(document.querySelectorAll('#itens-body tr.item-servico')).map(tr => ({
    requisicao: (tr.querySelector('.item-requisicao') || {}).value || '',
    servico: (tr.querySelector('.item-nome') || {}).value || '',
    quantidade: parseFloat((tr.querySelector('.item-quantidade') || {}).value || '0'),
    preco: parseFloat((tr.querySelector('.item-preco') || {}).value || '0')
  }));
}

function montarDiscriminacaoItens(itens) {
  const competencia = document.getElementById('info-comp').textContent || '';
  const linhas = ['Prestacao de servicos referente a competencia ' + competencia + '.'];
  const agrupados = {};
  itens.forEach(it => {
    const chave = it.servico.trim() + '|' + valorMoeda(it.preco);
    if (!agrupados[chave]) agrupados[chave] = { servico:it.servico.trim(), quantidade:0, preco:it.preco, total:0 };
    agrupados[chave].quantidade += it.quantidade;
    agrupados[chave].total += it.quantidade * it.preco;
  });
  Object.keys(agrupados).forEach(chave => {
    const it = agrupados[chave];
    linhas.push('- ' + it.servico + ': ' + parseFloat(it.quantidade.toFixed(4)) + ' x R$ ' + valorMoeda(it.preco) + ' = R$ ' + valorMoeda(it.total));
  });
  return linhas.join('\n').substring(0, 2000);
}

function recalcularItensServico(atualizarRetencoes) {
  let total = 0;
  document.querySelectorAll('#itens-body tr.item-servico').forEach(tr => {
    if (!ITENS_EDITAVEIS) return;
    const qtd = parseFloat(tr.querySelector('.item-quantidade').value || '0');
    const preco = parseFloat(tr.querySelector('.item-preco').value || '0');
    const linha = Math.round(((qtd > 0 ? qtd : 0) * (preco >= 0 ? preco : 0) + Number.EPSILON) * 100) / 100;
    tr.querySelector('.item-total').textContent = 'R$ ' + valorMoeda(linha).replace('.', ',');
    total += linha;
  });
  if (!ITENS_EDITAVEIS) {
    document.querySelectorAll('#itens-body tr.item-servico').forEach(tr => {
      const texto = tr.querySelector('.item-total').textContent.replace(/[^0-9,.-]/g, '').replace(',', '.');
      total += parseFloat(texto || '0');
    });
  }
  total = Math.round((total + Number.EPSILON) * 100) / 100;
  document.getElementById('itens-total').textContent = 'R$ ' + valorMoeda(total).replace('.', ',');
  set('valor-servicos', valorMoeda(total));
  document.getElementById('info-total').textContent = 'R$ ' + valorMoeda(total).replace('.', ',');
  if (atualizarRetencoes) {
    const itens = coletarItensServico();
    if (itens.length && itens.every(it => it.servico.trim() && it.quantidade > 0 && it.preco >= 0)) {
      set('discriminacao', montarDiscriminacaoItens(itens));
    }
    aplicarRetencoesUnicampTemporario(true);
  }
}

function validarItensServico() {
  const itens = coletarItensServico();
  if (!itens.length) { alerta('Adicione pelo menos um servico.', 'erro'); return false; }
  for (let i = 0; i < itens.length; i++) {
    if (!itens[i].servico.trim()) { alerta('Informe o nome do servico na linha ' + (i + 1) + '.', 'erro'); return false; }
    if (!Number.isFinite(itens[i].quantidade) || itens[i].quantidade <= 0) { alerta('Informe uma quantidade valida na linha ' + (i + 1) + '.', 'erro'); return false; }
    if (!Number.isFinite(itens[i].preco) || itens[i].preco < 0) { alerta('Informe um preco valido na linha ' + (i + 1) + '.', 'erro'); return false; }
  }
  if (parseFloat(document.getElementById('valor-servicos').value || '0') <= 0) { alerta('O valor total dos servicos deve ser maior que zero.', 'erro'); return false; }
  return true;
}

function aplicarRetencoesUnicampTemporario(sobrescrever) {
  if (!UNICAMP_TEMPORARIO) return;
  const valor = parseFloat(document.getElementById('valor-servicos').value || '0');
  if (!valor || valor <= 0) return;
  set('aliquota', '5');
  const iss = valorMoeda(valor * 0.05);
  const ir = valorMoeda(valor * 0.048);
  const cp = valorMoeda(valor * 0.11);
  if (sobrescrever || !parseFloat(document.getElementById('issqn-apurado').value || '0')) set('issqn-apurado', iss);
  if (sobrescrever || !parseFloat(document.getElementById('valor-irrf').value || '0')) set('valor-irrf', ir);
  if (sobrescrever || !parseFloat(document.getElementById('valor-cp').value || '0')) set('valor-cp', cp);
}

function carregarDados() {
  document.getElementById('loading').style.display = 'block';
  fetch(`api/buscar_relatorio.php?id=${ID}`)
    .then(r => r.json())
    .then(resp => {
      document.getElementById('loading').style.display = 'none';
      if (!resp.ok) { alerta('Erro: ' + resp.mensagem, 'erro'); return; }

      REF  = resp.ref;
      NFSE = resp.nfse;
      UNICAMP_TEMPORARIO = !!resp.unicamp_temporario;
      const p = resp.payload, rel = resp.relatorio, emp = resp.empresa;
      const rascunho = resp.rascunho;

      // Emitentes -> dropdown
      const sel = document.getElementById('emitente');
      sel.innerHTML = '';
      (resp.emitentes || []).forEach(e => {
        EMITENTES[e.codigo] = e;
        const op = document.createElement('option');
        op.value = e.codigo;
        op.textContent = e.nome + ' (CNPJ ' + (e.cnpj || 's/ CNPJ') + ')';
        sel.appendChild(op);
      });
      sel.value = resp.emitente_atual;

      // Indica que o emissor veio automaticamente do cadastro do cliente (campo tipo)
      const infoEm = document.getElementById('emitente-auto-info');
      if (resp.emitente_auto) {
        infoEm.innerHTML = 'Definido automaticamente pelo cadastro do cliente (tipo = <strong>' + resp.emitente_atual + '</strong>). Voce pode trocar se necessario.';
      } else {
        infoEm.innerHTML = 'Cliente sem empresa definida no cadastro ?" selecione manualmente.';
      }

      document.getElementById('titulo-rel').textContent = 'Relatorio #' + rel.id;
      document.getElementById('info-empresa').textContent = emp.nome_fantasia || emp.razao_social || '-';
      document.getElementById('info-comp').textContent    = (rel.mes||'') + '/' + (rel.ano||'');
      document.getElementById('info-total').textContent   = 'R$ ' + parseFloat(resp.total||0).toFixed(2).replace('.',',');

      // Itens
      ITENS_EDITAVEIS = !NFSE || ['rascunho', 'erro'].indexOf(NFSE.status) !== -1;
      renderizarItens(resp.itens || []);

      // Status
      if (NFSE) {
        const cores = { rascunho:'#f39c12', autorizada:'#27ae60', erro:'#e74c3c', processando:'#2980b9', cancelada:'#7f8c8d', enviada:'#8e44ad' };
        const cor = cores[NFSE.status] || '#555';
        let extra = '';
        if (NFSE.emitente)    extra += ` &nbsp;|&nbsp; Emissor: <strong>${NFSE.emitente}</strong>`;
        if (NFSE.numero_nfse) extra += ` &nbsp;|&nbsp; Numero: <strong>${NFSE.numero_nfse}</strong>`;
        if (NFSE.url_pdf)     extra += ` &nbsp;<a href="${NFSE.url_pdf}" target="_blank" title="Abrir PDF" aria-label="Abrir PDF"><i class="bi bi-file-earmark-pdf"></i></a>`;
        if (NFSE.mensagem_erro) extra += `<br><small style="color:#e74c3c">${NFSE.mensagem_erro}</small>`;
        document.getElementById('status-nfse').innerHTML = `Status: <span style="color:${cor};font-weight:bold">${NFSE.status}</span>${extra}`;
        if (NFSE.status === 'autorizada') document.getElementById('btn-cancelar-nota').style.display = 'inline-block';
        if (['enviada', 'processando', 'autorizada', 'cancelada'].indexOf(NFSE.status) !== -1) {
          document.getElementById('btn-salvar').disabled = true;
          document.getElementById('btn-salvar').title = 'A nota ja foi enviada e nao pode ser sobrescrita como rascunho.';
          document.getElementById('btn-emitir').disabled = true;
          document.getElementById('btn-emitir').title = NFSE.status === 'cancelada'
            ? 'Prepare a reemissao pela aba Canceladas.'
            : 'A nota ja foi enviada.';
        }
      }

      // Preenche tomador a partir do payload do servidor
      set('tomador-cnpj',   p.tomador.cnpj || '');
      set('tomador-razao',  p.tomador.razao_social);
      set('end-logradouro', p.tomador.endereco.logradouro);
      set('end-numero',     p.tomador.endereco.numero);
      set('end-complemento', p.tomador.endereco.complemento);
      set('end-bairro',     p.tomador.endereco.bairro);
      set('end-cep',        p.tomador.endereco.cep);
      set('end-muni',       p.tomador.endereco.codigo_municipio);
      set('end-uf',         p.tomador.endereco.uf);

      // Preenche os dados fiscais do servico (vindos do catalogo / municipio)
      set('valor-servicos', p.servico.valor_servicos);
      set('aliquota',       p.servico.aliquota);
      set('issqn-apurado',  p.servico.valor_issqn_apurado || '');
      set('item-lc',        p.servico.item_lista_servico);
      set('cod-nac',        p.servico.codigo_tributacao_nacional_iss);
      set('cod-trib',       p.servico.codigo_tributario_municipio);
      set('municipio-incidencia-opcao', p.servico.municipio_incidencia_opcao || 'prestador');
      set('codigo-municipio-prestacao', p.servico.codigo_municipio_prestacao || document.getElementById('prestador-muni').value);
      set('nbs',            p.servico.codigo_nbs);
      set('cnae',           p.servico.codigo_cnae);
      set('finalidade-emissao', p.servico.finalidade_emissao || '0');
      set('consumidor-final', p.servico.consumidor_final || '0');
      set('codigo-indicador-operacao', p.servico.codigo_indicador_operacao || '030101');
      set('indicador-destinatario', p.servico.indicador_destinatario || '0');
      set('pis-cofins-cst', p.servico.situacao_tributaria_pis_cofins || '00');
      set('tipo-retencao-pis-cofins', p.servico.tipo_retencao_pis_cofins || '0');
      set('valor-irrf', p.servico.valor_irrf || '0.00');
      set('valor-csll', p.servico.valor_csll || '0.00');
      set('valor-cp', p.servico.valor_cp || '0.00');
      set('ibs-cbs-cst', p.servico.ibs_cbs_situacao_tributaria || '000');
      set('ibs-cbs-class', p.servico.ibs_cbs_classificacao_tributaria || '000001');
      set('discriminacao',  p.servico.discriminacao);
      document.getElementById('iss-retido').value = p.servico.iss_retido ? 'true' : 'false';

      // Aviso de revisao fiscal (tipo de servico detectado)
      const f = resp.fiscal || {};
      let avisoMsg = `Tipo de servico detectado: <strong>${f.rotulo || '-'}</strong>. Aliquota sugerida: <strong>${f.aliquota || 0}%</strong> (municipio do tomador).`;
      let avisoCor = '#d6eaf8', avisoBorda = '#2980b9';
      if (f.revisar) {
        avisoMsg = '<strong>ATENCAO:</strong> servico de mao de obra/guarda detectado. Confira item LC116, NBS, aliquota e retencoes (ISS/INSS/IR) conforme a contabilidade antes de emitir. ' + avisoMsg;
        avisoCor = '#fdebd0'; avisoBorda = '#e67e22';
      }
      document.getElementById('aviso-fiscal').innerHTML =
        `<div style="padding:10px;margin-bottom:10px;background:${avisoCor};border:1px solid ${avisoBorda};border-radius:3px;font-size:12px">${avisoMsg}</div>`;

      // Preenche prestador (CNPJ/IM/IBGE) + natureza conforme o emitente
      aplicarEmitente(sel.value);
      if (rascunho) aplicarRascunho(rascunho);
      // Rascunhos antigos podiam guardar um total manual divergente das linhas.
      // A grade passa a ser a fonte de verdade e corrige a exibicao ao carregar.
      recalcularItensServico(false);
      aplicarVencimentoSugerido(resp.vencimento_sugerido);
      aplicarRetencoesUnicampTemporario(!rascunho);
      atualizarMunicipioIncidencia();

      document.getElementById('conteudo').style.display = 'block';
    })
    .catch(() => alerta('Erro de conexao ao carregar relatorio.', 'erro'));
}

// Aplica os dados do emitente escolhido (apenas prestador + natureza).
// Os dados fiscais do servico vem do catalogo (nao do emitente).
function aplicarEmitente(codigo) {
  const e = EMITENTES[codigo];
  if (!e) return;
  set('prestador-cnpj', e.cnpj);
  set('prestador-im',   e.inscricao_municipal);
  set('prestador-muni', e.codigo_municipio);
  document.getElementById('natureza').value = String(e.natureza_operacao || '1');
  atualizarMunicipioIncidencia();
}

function atualizarMunicipioIncidencia() {
  const opcao = document.getElementById('municipio-incidencia-opcao');
  const campo = document.getElementById('codigo-municipio-prestacao');
  if (!opcao || !campo) return;
  if (opcao.value === 'prestador') campo.value = document.getElementById('prestador-muni').value || '';
  if (opcao.value === 'tomador') campo.value = document.getElementById('end-muni').value || '';
}

function aplicarRascunho(p) {
  if (!p || typeof p !== 'object') return;
  const prest = p.prestador || {};
  const tom = p.tomador || {};
  const end = tom.endereco || {};
  const serv = p.servico || {};

  set('natureza', p.natureza_operacao);
  set('prestador-cnpj', prest.cnpj);
  set('prestador-im', prest.inscricao_municipal);
  set('prestador-muni', prest.codigo_municipio);
  set('tomador-cnpj', tom.cnpj);
  set('tomador-razao', tom.razao_social);
  set('end-logradouro', end.logradouro);
  set('end-numero', end.numero);
  set('end-complemento', end.complemento);
  set('end-bairro', end.bairro);
  set('end-cep', end.cep);
  set('end-muni', end.codigo_municipio);
  set('end-uf', end.uf);
  set('valor-servicos', serv.valor_servicos);
  set('aliquota', serv.aliquota);
  set('issqn-apurado', serv.valor_issqn_apurado || '');
  set('item-lc', serv.item_lista_servico);
  set('cod-nac', serv.codigo_tributacao_nacional_iss);
  set('cod-trib', serv.codigo_tributario_municipio);
  set('municipio-incidencia-opcao', serv.municipio_incidencia_opcao || 'manual');
  set('codigo-municipio-prestacao', serv.codigo_municipio_prestacao || '');
  atualizarMunicipioIncidencia();
  set('nbs', serv.codigo_nbs);
  set('cnae', serv.codigo_cnae);
  set('finalidade-emissao', serv.finalidade_emissao || '0');
  set('consumidor-final', serv.consumidor_final || '0');
  set('codigo-indicador-operacao', serv.codigo_indicador_operacao || '030101');
  set('indicador-destinatario', serv.indicador_destinatario || '0');
  set('pis-cofins-cst', serv.situacao_tributaria_pis_cofins || '00');
  set('tipo-retencao-pis-cofins', serv.tipo_retencao_pis_cofins || '0');
  set('valor-irrf', serv.valor_irrf || '0.00');
  set('valor-csll', serv.valor_csll || '0.00');
  set('valor-cp', serv.valor_cp || '0.00');
  set('ibs-cbs-cst', serv.ibs_cbs_situacao_tributaria || '000');
  set('ibs-cbs-class', serv.ibs_cbs_classificacao_tributaria || '000001');
  set('discriminacao', serv.discriminacao);
  document.getElementById('iss-retido').value = serv.iss_retido ? 'true' : 'false';
  if (ITENS_EDITAVEIS && Array.isArray(p.itens_servico) && p.itens_servico.length) {
    renderizarItens(p.itens_servico);
  }

  const info = serv.informacoes_complementares || '';
  const venc = info.match(/Vencimento:\s*(\d{2})\/(\d{2})\/(\d{4})/i);
  if (venc) set('vencimento', venc[3] + '-' + venc[2] + '-' + venc[1]);
}

function aplicarVencimentoSugerido(vencimento) {
  const campo = document.getElementById('vencimento');
  if (!campo || campo.value) return;
  if (vencimento && vencimento.data) campo.value = vencimento.data;
}

function buscarIbge(cep) {
  cep = cep.replace(/\D/g,'');
  if (cep.length !== 8) return;
  fetch(`api/buscar_ibge.php?cep=${cep}`).then(r => r.json()).then(resp => {
    if (resp.ok) { set('end-muni', resp.ibge); if (resp.uf) set('end-uf', resp.uf); atualizarMunicipioIncidencia(); }
  });
}

function coletarPayload() {
  return {
    data_emissao: new Date().toISOString(),
    natureza_operacao: parseInt(document.getElementById('natureza').value),
    optante_simples_nacional: !!(EMITENTES[document.getElementById('emitente').value] || {}).simples_nacional,
    itens_servico: coletarItensServico(),
    prestador: {
      cnpj: document.getElementById('prestador-cnpj').value.replace(/\D/g,''),
      inscricao_municipal: document.getElementById('prestador-im').value,
      codigo_municipio: document.getElementById('prestador-muni').value,
    },
    tomador: {
      cnpj: document.getElementById('tomador-cnpj').value.replace(/\D/g,''),
      razao_social: document.getElementById('tomador-razao').value,
      endereco: {
        logradouro: document.getElementById('end-logradouro').value,
        numero: document.getElementById('end-numero').value,
        complemento: document.getElementById('end-complemento').value,
        bairro: document.getElementById('end-bairro').value,
        codigo_municipio: document.getElementById('end-muni').value,
        uf: document.getElementById('end-uf').value.toUpperCase(),
        cep: document.getElementById('end-cep').value.replace(/\D/g,''),
      }
    },
    servico: {
      valor_servicos: parseFloat(document.getElementById('valor-servicos').value),
      aliquota: parseFloat(document.getElementById('aliquota').value),
      valor_issqn_apurado: parseFloat(document.getElementById('issqn-apurado').value || '0'),
      iss_retido: document.getElementById('iss-retido').value === 'true',
      item_lista_servico: document.getElementById('item-lc').value,
      codigo_tributacao_nacional_iss: document.getElementById('cod-nac').value,
      codigo_tributario_municipio: document.getElementById('cod-trib').value,
      municipio_incidencia_opcao: document.getElementById('municipio-incidencia-opcao').value,
      codigo_municipio_prestacao: document.getElementById('codigo-municipio-prestacao').value.replace(/\D/g,''),
      codigo_nbs: document.getElementById('nbs').value,
      codigo_cnae: document.getElementById('cnae').value,
      finalidade_emissao: document.getElementById('finalidade-emissao').value,
      consumidor_final: document.getElementById('consumidor-final').value,
      codigo_indicador_operacao: document.getElementById('codigo-indicador-operacao').value,
      indicador_destinatario: document.getElementById('indicador-destinatario').value,
      situacao_tributaria_pis_cofins: document.getElementById('pis-cofins-cst').value.replace(/\D/g,'') || '00',
      tipo_retencao_pis_cofins: document.getElementById('tipo-retencao-pis-cofins').value,
      valor_irrf: parseFloat(document.getElementById('valor-irrf').value || '0'),
      valor_csll: parseFloat(document.getElementById('valor-csll').value || '0'),
      valor_cp: parseFloat(document.getElementById('valor-cp').value || '0'),
      ibs_cbs_situacao_tributaria: document.getElementById('ibs-cbs-cst').value.replace(/\D/g,''),
      ibs_cbs_classificacao_tributaria: document.getElementById('ibs-cbs-class').value.replace(/\D/g,''),
      discriminacao: document.getElementById('discriminacao').value,
      informacoes_complementares: vencimentoTexto(),
    }
  };
}

// Monta a info complementar com a data de vencimento (formato dd/mm/aaaa)
function vencimentoTexto() {
  const v = document.getElementById('vencimento').value;
  if (!v) return '';
  const [a, m, d] = v.split('-');
  return 'Vencimento: ' + d + '/' + m + '/' + a;
}

document.addEventListener('input', function(e) {
  if (e.target && e.target.id === 'valor-servicos') aplicarRetencoesUnicampTemporario(true);
});

function limparErros() {
  document.querySelectorAll('.campo.erro').forEach(el => {
    el.classList.remove('erro'); el.querySelector('.msg-erro').textContent = '';
  });
  document.getElementById('alerta-container').innerHTML = '';
}
function marcarErro(campo, msg) {
  const el = document.getElementById('c-' + campo);
  if (el) { el.classList.add('erro'); el.querySelector('.msg-erro').textContent = msg; }
}
function validarVencimentoObrigatorio() {
  const campo = document.getElementById('vencimento');
  if (campo && campo.value) return true;
  marcarErro('vencimento', 'Informe a data de vencimento antes de salvar ou emitir.');
  alerta('Data de vencimento obrigatoria. Confira o campo destacado antes de continuar.', 'erro');
  if (campo) campo.focus();
  return false;
}
function mapearCampoErro(campo) {
  const map = {
    'prestador.cnpj':'prestador-cnpj','prestador.inscricao_municipal':'prestador-im','prestador.codigo_municipio':'prestador-muni',
    'tomador.cnpj':'tomador-cnpj','tomador.cpf':'tomador-cnpj','tomador.razao_social':'tomador-razao',
    'tomador.endereco.logradouro':'end-logradouro','tomador.endereco.numero':'end-numero',
    'tomador.endereco.complemento':'end-complemento','tomador.endereco.bairro':'end-bairro',
    'tomador.endereco.cep':'end-cep','tomador.endereco.codigo_municipio':'end-muni','tomador.endereco.uf':'end-uf',
    'servico.valor_servicos':'valor','servico.aliquota':'aliquota','servico.valor_issqn_apurado':'issqn-apurado','valor_issqn_apurado':'issqn-apurado','servico.item_lista_servico':'item-lc',
    'codigo_tributacao_nacional_iss':'cod-nac','servico.codigo_tributacao_nacional_iss':'cod-nac','servico.discriminacao':'discriminacao',
    'municipio_incidencia_opcao':'municipio-incidencia-opcao','servico.municipio_incidencia_opcao':'municipio-incidencia-opcao',
    'codigo_municipio_prestacao':'codigo-municipio-prestacao','servico.codigo_municipio_prestacao':'codigo-municipio-prestacao',
    'situacao_tributaria_pis_cofins':'pis-cofins-cst','servico.situacao_tributaria_pis_cofins':'pis-cofins-cst',
    'tipo_retencao_pis_cofins':'tipo-retencao-pis-cofins','servico.tipo_retencao_pis_cofins':'tipo-retencao-pis-cofins',
    'valor_irrf':'valor-irrf','servico.valor_irrf':'valor-irrf','valor_csll':'valor-csll','servico.valor_csll':'valor-csll',
    'valor_cp':'valor-cp','servico.valor_cp':'valor-cp',
    'codigo_indicador_operacao':'codigo-indicador-operacao','servico.codigo_indicador_operacao':'codigo-indicador-operacao',
  };
  return map[campo] || null;
}

function emitir() {
  limparErros();
  if (!validarItensServico()) return;
  if (!validarVencimentoObrigatorio()) return;
  const codigoEm = document.getElementById('emitente').value;
  fetch('api/emitir_nfse.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ id: ID, emitente: codigoEm, payload: coletarPayload() })
  })
  .then(r => r.json())
  .then(resp => {
    if (resp.ok) {
      alerta('NFS-e enviada para processamento! Acompanhe na listagem.', 'sucesso');
      setTimeout(() => window.location.href = 'index.php', 2500);
    } else {
      alerta('Erro ao emitir: ' + (resp.mensagem || 'Verifique os campos.'), 'erro');
      const erros = (resp.detalhes && resp.detalhes.erros) ? resp.detalhes.erros : [];
      erros.forEach(e => { const c = mapearCampoErro(e.campo); if (c) marcarErro(c, e.mensagem); });
    }
  })
  .catch(() => alerta('Erro de conexao ao emitir.', 'erro'));
}

function salvarRascunho() {
  limparErros();
  if (!validarItensServico()) return;
  if (!validarVencimentoObrigatorio()) return;
  const btn = document.getElementById('btn-salvar');
  const codigoEm = document.getElementById('emitente').value;
  btn.disabled = true;
  btn.textContent = '?';

  fetch('api/salvar_rascunho.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ id: ID, emitente: codigoEm, payload: coletarPayload() })
  })
  .then(r => r.json())
  .then(resp => {
    if (resp.ok) {
      alerta('Rascunho salvo com sucesso.', 'sucesso');
      setTimeout(() => window.location.href = 'index.php', 1200);
    } else {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-floppy"></i>';
      alerta('Erro ao salvar rascunho: ' + (resp.mensagem || ''), 'erro');
    }
  })
  .catch(() => {
    btn.disabled = false;
    btn.innerHTML = '<i class="bi bi-floppy"></i>';
    alerta('Erro de conexao ao salvar rascunho.', 'erro');
  });
}

function toggleCancelar() {
  const d = document.getElementById('div-cancelar');
  d.style.display = d.style.display === 'none' ? 'block' : 'none';
}
document.getElementById('justificativa-cancelar').addEventListener('input', function() {
  document.getElementById('cont-justificativa').textContent = this.value.length + '/255';
});
document.getElementById('municipio-incidencia-opcao').addEventListener('change', atualizarMunicipioIncidencia);
document.getElementById('end-muni').addEventListener('input', atualizarMunicipioIncidencia);
document.getElementById('prestador-muni').addEventListener('input', atualizarMunicipioIncidencia);
document.getElementById('itens-body').addEventListener('input', function(e) {
  if (e.target && (e.target.classList.contains('item-quantidade') || e.target.classList.contains('item-preco'))) {
    recalcularItensServico(true);
  }
});
function cancelar() {
  const j = document.getElementById('justificativa-cancelar').value;
  if (j.length < 15) { alerta('Justificativa deve ter ao menos 15 caracteres.', 'erro'); return; }
  if (!confirm('Confirma o cancelamento desta NFS-e?')) return;
  fetch('api/cancelar_nfse.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ref: REF, justificativa: j })
  })
  .then(async r => {
    const texto = await r.text();
    try { return JSON.parse(texto); }
    catch (e) {
      throw new Error('Resposta invalida do servidor (HTTP ' + r.status + '): ' + (texto || 'sem conteudo'));
    }
  })
  .then(resp => {
    if (resp.ok) { alerta('NFS-e cancelada e preservada no historico.', 'sucesso'); setTimeout(() => window.location.href = 'historico.php?aba=canceladas', 1500); }
    else {
      let detalhe = resp.detalhes;
      if (detalhe && typeof detalhe === 'object') {
        if (Array.isArray(detalhe.erros)) {
          detalhe = detalhe.erros.map(e => [e.codigo, e.mensagem, e.correcao].filter(Boolean).join(' - ')).join(' | ');
        } else {
          detalhe = detalhe.mensagem || detalhe.message || JSON.stringify(detalhe);
        }
      }
      const partes = [resp.mensagem, detalhe, resp.http ? 'HTTP ' + resp.http : ''].filter(Boolean);
      alerta('Erro ao cancelar: ' + partes.join(' - '), 'erro');
    }
  })
  .catch(erro => alerta('Erro ao cancelar: ' + erro.message, 'erro'));
}

if (ID) carregarDados();
else alerta('ID do relatorio nao informado.', 'erro');
</script>
</body>
</html>




