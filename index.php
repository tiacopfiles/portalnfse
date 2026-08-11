<?php header('Content-Type: text/html; charset=utf-8'); ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<link rel="stylesheet" href="assets/bootstrap-icons.css">
<title>NFS-e — Emissao de Notas</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: Arial, sans-serif; font-size: 14px; background: #f0f0f0; }
header { background: #2c3e50; color: #fff; padding: 12px 20px; }
header h1 { font-size: 18px; }
nav a { color: #aed6f1; margin-right: 16px; text-decoration: none; font-size: 13px; }
nav a:hover { color: #fff; }
.container { max-width: 1200px; margin: 20px auto; padding: 0 10px; }
.filtros { background: #fff; padding: 14px; border: 1px solid #ccc; margin-bottom: 16px; display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
.filtros label { font-size: 12px; color: #555; }
.filtros input, .filtros select { display: block; padding: 6px 8px; border: 1px solid #ccc; margin-top: 3px; }
.btn { display:inline-flex; align-items:center; justify-content:center; min-width:34px; height:30px; padding:0 10px; border:0; border-radius:3px; color:#fff; text-decoration:none; font-size:15px; line-height:1; cursor:pointer; vertical-align:middle; white-space:nowrap; font-family:Arial,sans-serif; }
.btn:hover { filter:brightness(.92); }
.btn:disabled { opacity:.6; cursor:not-allowed; }
.btn-filtro { background:#2c3e50; min-width:44px; }
.btn-ver { background:#2980b9; }
.btn-pdf { background:#27ae60; }
.btn-emitir { background:#27ae60; min-width:44px; }
.btn-calcular { background:#27ae60; min-width:44px; }
.acoes-cell { display:flex; gap:5px; align-items:center; flex-wrap:nowrap; }
table { width: 100%; border-collapse: collapse; background: #fff; }
th { background: #34495e; color: #fff; padding: 8px 10px; text-align: left; font-size: 13px; }
td { padding: 7px 10px; border-bottom: 1px solid #e0e0e0; font-size: 13px; }
tr:hover td { background: #f9f9f9; }
.badge { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 11px; font-weight: bold; }
.badge-pendente    { background: #f39c12; color: #fff; }
.badge-processando { background: #3498db; color: #fff; }
.badge-autorizada  { background: #27ae60; color: #fff; }
.badge-erro        { background: #e74c3c; color: #fff; }
.badge-cancelada   { background: #95a5a6; color: #fff; }
.badge-enviada     { background: #8e44ad; color: #fff; }
#msg-carregando { text-align: center; padding: 30px; color: #777; }
.status-progresso { display:inline-block; width:13px; height:13px; border-radius:50%; vertical-align:middle; border:1px solid rgba(0,0,0,.2); }
.status-vermelho { background:#e74c3c; }
.status-amarelo { background:#f1c40f; }
.status-verde { background:#27ae60; }
.legenda-status { background:#fff; border:1px solid #ccc; padding:8px 12px; margin-bottom:10px; font-size:12px; color:#555; }
.legenda-status span { margin-right:16px; white-space:nowrap; }
.acoes-massa { background:#fff; border:1px solid #ccc; padding:10px 14px; margin-bottom:10px; display:flex; align-items:center; gap:12px; }
#msg-massa { font-size:13px; color:#555; }
.btn-exportar { background:#16a085; min-width:44px; }
.modal-backdrop { position:fixed; inset:0; background:rgba(0,0,0,.45); display:none; align-items:center; justify-content:center; z-index:1000; padding:16px; }
.modal-backdrop.ativo { display:flex; }
.modal { width:100%; max-width:420px; background:#fff; border:1px solid #bbb; box-shadow:0 12px 32px rgba(0,0,0,.25); }
.modal-header { background:#34495e; color:#fff; padding:12px 14px; display:flex; align-items:center; justify-content:space-between; gap:10px; }
.modal-header h2 { font-size:16px; font-weight:bold; }
.modal-close { background:transparent; border:0; color:#fff; cursor:pointer; font-size:18px; line-height:1; }
.modal-body { padding:16px 14px; }
.modal-body label { display:block; font-size:12px; color:#555; margin-bottom:4px; }
.modal-body select { width:100%; padding:8px; border:1px solid #bbb; }
.modal-footer { padding:0 14px 14px; display:flex; justify-content:flex-end; gap:8px; }
.btn-cancelar { background:#7f8c8d; }
</style>
</head>
<body>
<header>
  <h1>NFS-e — Emissao de Notas Fiscais de Servico</h1>
  <nav style="margin-top:6px">
    <a href="index.php">Relatorios</a>
    <a href="historico.php">Historico de Notas</a>
    <a href="fila_contas_receber.php">Fila Contas a Receber</a>
    <a href="config_setup.php">Configuracao</a>
  </nav>
</header>

<div class="container">
  <div class="filtros">
    <div>
      <label>Empresa</label>
      <input type="text" id="f-empresa" placeholder="Razao social / fantasia">
    </div>
    <div>
      <label>Emissor</label>
      <select id="f-emissor">
        <option value="">Todos</option>
        <option value="ACOP">ACOP</option>
        <option value="GLOBAL">GLOBAL</option>
      </select>
    </div>
    <div>
      <label>Mes</label>
      <input type="text" id="f-mes" placeholder="Ex: 06" style="width:70px">
    </div>
    <div>
      <label>Ano</label>
      <input type="text" id="f-ano" placeholder="Ex: 2026" style="width:90px" value="<?= date('Y') ?>">
    </div>
    <div>
      <label>Status NFS-e</label>
      <select id="f-status">
        <option value="">Todos</option>
        <option value="pendente" selected>Pendentes (sem nota)</option>
        <option value="processando">Processando</option>
        <option value="autorizada">Autorizada</option>
        <option value="erro">Erro</option>
        <option value="cancelada">Cancelada</option>
      </select>
    </div>
    <div><button class="btn btn-filtro" onclick="carregar()" title="Filtrar" aria-label="Filtrar"><i class="bi bi-search"></i></button></div>
    <div><button class="btn btn-calcular" onclick="calcularValores()" id="btn-calc" title="Calcular valores" aria-label="Calcular valores"><i class="bi bi-calculator"></i></button></div>
  </div>

  <div id="msg-calc" style="display:none;padding:10px;margin-bottom:12px;border-radius:3px;font-size:13px"></div>
  <div class="acoes-massa">
    <button class="btn btn-emitir" id="btn-emitir-massa" onclick="emitirSelecionadas()" title="Emitir selecionadas" aria-label="Emitir selecionadas"><i class="bi bi-send-check"></i></button>
    <button class="btn btn-exportar" onclick="abrirModalExportacao()" title="Exportar comparativo Excel" aria-label="Exportar comparativo Excel"><i class="bi bi-file-earmark-spreadsheet"></i></button>
    <span id="msg-massa">Selecione os rascunhos que deseja emitir.</span>
  </div>
  <div class="legenda-status">
    <span><i class="status-progresso status-vermelho"></i> Nao iniciado / erro / cancelado</span>
    <span><i class="status-progresso status-amarelo"></i> Rascunho salvo</span>
    <span><i class="status-progresso status-verde"></i> Enviado</span>
  </div>
  <div id="msg-carregando">Carregando...</div>

  <table id="tabela" style="display:none">
    <thead>
      <tr>
        <th style="text-align:center"><input type="checkbox" id="selecionar-todos" title="Selecionar todos os rascunhos visiveis" onchange="selecionarTodos(this.checked)"></th>
        <th title="Progresso">Status</th>
        <th>#Rel</th>
        <th>Emissor</th>
        <th>Empresa</th>
        <th>CNPJ</th>
        <th>Competencia</th>
        <th>Periodo</th>
        <th>Valor Total</th>
        <th>Status NFS-e</th>
        <th>Numero NF</th>
        <th>Acao</th>
      </tr>
    </thead>
    <tbody id="tbody"></tbody>
  </table>
  <div id="msg-vazio" style="display:none; text-align:center; padding:30px; color:#777">Nenhum relatorio encontrado.</div>
</div>

<div class="modal-backdrop" id="modal-exportacao" role="dialog" aria-modal="true" aria-labelledby="modal-exportacao-titulo">
  <div class="modal">
    <div class="modal-header">
      <h2 id="modal-exportacao-titulo">Exportar comparativo</h2>
      <button type="button" class="modal-close" onclick="fecharModalExportacao()" title="Fechar" aria-label="Fechar"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="modal-body">
      <label>Empresa emissora</label>
      <select id="export-emitente">
        <option value="">Selecione...</option>
        <option value="GLOBAL">GLOBAL</option>
        <option value="ACOP">ACOP</option>
      </select>
      <div id="msg-exportacao" style="display:none;margin-top:10px;color:#c0392b;font-size:13px"></div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-cancelar" onclick="fecharModalExportacao()">Cancelar</button>
      <button type="button" class="btn btn-exportar" onclick="exportarComparativo()" title="Baixar Excel" aria-label="Baixar Excel"><i class="bi bi-download"></i></button>
    </div>
  </div>
</div>

<script>
function statusBadge(s) {
  if (!s) return '<span class="badge badge-pendente">Pendente</span>';
  const m = {
    rascunho:'badge-pendente', enviada:'badge-enviada', processando:'badge-processando',
    autorizada:'badge-autorizada', erro:'badge-erro', cancelada:'badge-cancelada',
  };
  return `<span class="badge ${m[s]||'badge-pendente'}">${s.charAt(0).toUpperCase()+s.slice(1)}</span>`;
}

function progressoVisual(s) {
  if (s === 'rascunho') {
    return '<span class="status-progresso status-amarelo" title="Rascunho salvo; ainda nao emitido" aria-label="Rascunho salvo"></span>';
  }
  if (['enviada', 'processando', 'autorizada'].indexOf(s) !== -1) {
    return '<span class="status-progresso status-verde" title="NFS-e enviada" aria-label="NFS-e enviada"></span>';
  }
  const titulo = s === 'erro' ? 'Erro na emissao' : (s === 'cancelada' ? 'NFS-e cancelada' : 'Rascunho ainda nao iniciado');
  return `<span class="status-progresso status-vermelho" title="${titulo}" aria-label="${titulo}"></span>`;
}

function carregar() {
  const params = new URLSearchParams({
    empresa: document.getElementById('f-empresa').value,
    emissor: document.getElementById('f-emissor').value,
    mes:     document.getElementById('f-mes').value,
    ano:     document.getElementById('f-ano').value,
    status:  document.getElementById('f-status').value,
  });
  document.getElementById('msg-carregando').style.display = 'block';
  document.getElementById('tabela').style.display = 'none';
  document.getElementById('msg-vazio').style.display = 'none';

  return fetch('api/listar_relatorios.php?' + params)
    .then(r => r.json())
    .then(resp => {
      document.getElementById('msg-carregando').style.display = 'none';
      if (!resp.data || resp.data.length === 0) {
        document.getElementById('msg-vazio').style.display = 'block';
        return;
      }
      const tbody = document.getElementById('tbody');
      tbody.innerHTML = '';
      resp.data.forEach(row => {
        const nome = row.nome_fantasia || row.razao_social || '-';
        const emissor = row.emitente_cliente
          ? `<span class="badge" style="background:#34495e;color:#fff">${row.emitente_cliente}</span>`
          : '<span style="color:#999">-</span>';
        const tr = document.createElement('tr');
        const podeSelecionar = row.nfse_status === 'rascunho';
        tr.innerHTML = `
          <td style="text-align:center">${podeSelecionar ? `<input type="checkbox" class="selecionar-nota" value="${row.id}" onchange="atualizarSelecao()">` : ''}</td>
          <td style="text-align:center">${progressoVisual(row.nfse_status)}</td>
          <td>${row.id}</td>
          <td>${emissor}</td>
          <td>${nome}</td>`;
        tr.innerHTML += `
          <td>${row.cnpj || '-'}</td>
          <td>${(row.mes||'')}/${(row.ano||'')}</td>
          <td>${row.data_inicial || ''} a ${row.data_final || ''}</td>
          <td>${(row.valor_emitido != null || row.valor_cache != null) ? ('R$ ' + parseFloat(row.valor_emitido || row.valor_cache).toFixed(2).replace('.',',')) : '<span style="color:#999">—</span>'}</td>
          <td>${statusBadge(row.nfse_status)}</td>
          <td>${row.numero_nfse || '-'}</td>
          <td>
            <div class="acoes-cell">
              <a class="btn ${row.nfse_status === 'autorizada' ? 'btn-ver' : 'btn-emitir'}" href="rascunho.php?id=${row.id}" target="_blank" rel="noopener" title="${row.nfse_status === 'autorizada' ? 'Ver nota' : 'Emitir NFS-e'}" aria-label="${row.nfse_status === 'autorizada' ? 'Ver nota' : 'Emitir NFS-e'}">
                <i class="bi ${row.nfse_status === 'autorizada' ? 'bi-eye' : 'bi-send-check'}"></i>
              </a>
              ${row.url_pdf ? `<a class="btn btn-pdf" href="${row.url_pdf}" target="_blank" title="Abrir PDF" aria-label="Abrir PDF"><i class="bi bi-file-earmark-pdf"></i></a>` : ''}
            </div>
          </td>
        `;
        tbody.appendChild(tr);
      });
      document.getElementById('tabela').style.display = 'table';
      document.getElementById('selecionar-todos').checked = false;
      atualizarSelecao();
    })
    .catch(() => {
      document.getElementById('msg-carregando').innerHTML = 'Erro ao carregar. Verifique a conexao com o banco.';
    });
}

function checkboxesRascunho() {
  return Array.prototype.slice.call(document.querySelectorAll('.selecionar-nota'));
}

function selecionarTodos(marcar) {
  checkboxesRascunho().forEach(c => { c.checked = marcar; });
  atualizarSelecao();
}

function atualizarSelecao() {
  const todos = checkboxesRascunho();
  const selecionados = todos.filter(c => c.checked);
  const geral = document.getElementById('selecionar-todos');
  geral.checked = todos.length > 0 && selecionados.length === todos.length;
  geral.indeterminate = selecionados.length > 0 && selecionados.length < todos.length;
  document.getElementById('msg-massa').textContent = selecionados.length
    ? selecionados.length + ' rascunho(s) selecionado(s).'
    : 'Selecione os rascunhos que deseja emitir.';
}

function emitirSelecionadas() {
  const ids = checkboxesRascunho().filter(c => c.checked).map(c => parseInt(c.value));
  if (!ids.length) {
    document.getElementById('msg-massa').textContent = 'Nenhum rascunho selecionado.';
    return;
  }
  if (!confirm('Confirma a emissao de ' + ids.length + ' NFS-e? Cada rascunho sera enviado individualmente para a Focus.')) return;

  const btn = document.getElementById('btn-emitir-massa');
  const msg = document.getElementById('msg-massa');
  btn.disabled = true;
  let indice = 0, sucessos = 0, erros = [];

  function proxima() {
    if (indice >= ids.length) {
      btn.disabled = false;
      const resumo = 'Emissao concluida: ' + sucessos + ' enviada(s), ' + erros.length + ' com erro.'
        + (erros.length ? ' Relatorios com erro: ' + erros.join(', ') + '.' : '');
      msg.textContent = resumo;
      carregar().then(() => { msg.textContent = resumo; });
      return;
    }

    const id = ids[indice++];
    msg.textContent = 'Emitindo ' + indice + ' de ' + ids.length + ' (Relatorio #' + id + ')...';
    fetch('api/emitir_nfse.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: id, usar_rascunho: true })
    })
    .then(r => r.json())
    .then(resp => {
      if (resp.ok) sucessos++;
      else erros.push(id);
      proxima();
    })
    .catch(() => {
      erros.push(id);
      proxima();
    });
  }

  proxima();
}

function abrirModalExportacao() {
  document.getElementById('export-emitente').value = '';
  document.getElementById('msg-exportacao').style.display = 'none';
  document.getElementById('modal-exportacao').classList.add('ativo');
}

function fecharModalExportacao() {
  document.getElementById('modal-exportacao').classList.remove('ativo');
}

function exportarComparativo() {
  const emitente = document.getElementById('export-emitente').value;
  const msg = document.getElementById('msg-exportacao');
  if (!emitente) {
    msg.textContent = 'Selecione GLOBAL ou ACOP antes de exportar.';
    msg.style.display = 'block';
    return;
  }
  msg.style.display = 'none';
  window.location.href = 'api/exportar_comparativo.php?emitente=' + encodeURIComponent(emitente);
  fecharModalExportacao();
}

document.getElementById('modal-exportacao').addEventListener('click', function(e) {
  if (e.target === this) fecharModalExportacao();
});

document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') fecharModalExportacao();
});

// Calcula os valores que ainda nao estao no cache, em lotes, para o filtro atual
function calcularValores() {
  const btn = document.getElementById('btn-calc');
  const msg = document.getElementById('msg-calc');
  const params = () => new URLSearchParams({
    empresa: document.getElementById('f-empresa').value,
    emissor: document.getElementById('f-emissor').value,
    mes:     document.getElementById('f-mes').value,
    ano:     document.getElementById('f-ano').value,
  });
  btn.disabled = true; btn.textContent = '…';
  msg.style.display = 'block'; msg.style.background = '#d6eaf8'; msg.style.border = '1px solid #2980b9';
  msg.textContent = 'Calculando valores (primeira vez de cada relatorio e mais lenta)...';

  let totalFeitos = 0;
  function lote() {
    fetch('api/calcular_totais.php?limit=30&' + params())
      .then(r => r.json())
      .then(resp => {
        if (!resp.ok) throw new Error();
        totalFeitos += resp.processados;
        msg.textContent = `Calculados ${totalFeitos}... faltam ${resp.restantes}.`;
        if (resp.processados > 0 && resp.restantes > 0) {
          lote(); // continua o proximo lote
        } else {
          btn.disabled = false; btn.innerHTML = '<i class="bi bi-calculator"></i>';
          msg.style.background = '#d5f5e3'; msg.style.border = '1px solid #27ae60';
          msg.textContent = `Pronto! ${totalFeitos} valor(es) calculado(s). Atualizando lista...`;
          carregar();
        }
      })
      .catch(() => {
        btn.disabled = false; btn.innerHTML = '<i class="bi bi-calculator"></i>';
        msg.style.background = '#fadbd8'; msg.style.border = '1px solid #e74c3c';
        msg.textContent = 'Erro ao calcular valores.';
      });
  }
  lote();
}

carregar();
</script>
</body>
</html>
