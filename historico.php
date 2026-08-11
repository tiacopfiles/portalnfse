<?php header('Content-Type: text/html; charset=utf-8'); ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<link rel="stylesheet" href="assets/bootstrap-icons.css">
<title>Historico NFS-e</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: Arial, sans-serif; font-size: 14px; background: #f0f0f0; }
header { background: #2c3e50; color: #fff; padding: 12px 20px; }
header h1 { font-size: 18px; }
nav a { color: #aed6f1; margin-right: 16px; text-decoration: none; font-size: 13px; }
.container { max-width: 1250px; margin: 20px auto; padding: 0 10px; }
.abas { display:flex; gap:5px; margin-bottom:12px; }
.aba { border:1px solid #b9c2c9; background:#e9edef; color:#34495e; padding:9px 16px; border-radius:4px 4px 0 0; cursor:pointer; font-weight:bold; }
.aba.ativa { background:#fff; border-bottom-color:#fff; color:#1f618d; }
.filtros { background: #fff; padding: 14px; border: 1px solid #ccc; margin-bottom: 16px; display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
.filtros input, .filtros select { padding: 6px 8px; border: 1px solid #ccc; margin-top: 3px; }
.filtros label { display:block; font-size: 12px; color: #555; }
.btn { display:inline-flex; align-items:center; justify-content:center; min-width:32px; height:28px; padding:0 9px; border:0; border-radius:3px; color:#fff; text-decoration:none; font-size:14px; line-height:1; cursor:pointer; vertical-align:middle; white-space:nowrap; font-family:Arial,sans-serif; }
.btn:hover { filter:brightness(.92); }
.btn:disabled { opacity:.6; cursor:not-allowed; }
.btn-filtro { background:#2c3e50; min-width:42px; }
.btn-atualizar { background:#7f8c8d; }
.btn-ver { background:#2980b9; }
.btn-pdf { background:#27ae60; }
.btn-cancelar { background:#c0392b; }
.btn-reemitir { background:#d35400; }
.btn-fechar { background:#7f8c8d; }
.acoes-cell { display:flex; gap:5px; align-items:center; flex-wrap:nowrap; }
.aviso { display:none; padding:10px; margin-bottom:12px; border-radius:3px; font-size:13px; }
.aviso-info { display:block; background:#eaf2f8; border:1px solid #85c1e9; color:#1b4f72; }
.aviso-sucesso { display:block; background:#d5f5e3; border:1px solid #27ae60; color:#1e8449; }
.aviso-erro { display:block; background:#fadbd8; border:1px solid #e74c3c; color:#922b21; }
table { width: 100%; border-collapse: collapse; background: #fff; }
th { background: #34495e; color: #fff; padding: 8px 10px; text-align: left; font-size: 12px; }
td { padding: 6px 10px; border-bottom: 1px solid #e0e0e0; font-size: 12px; }
.badge { display: inline-block; padding: 2px 7px; border-radius: 3px; font-size: 11px; font-weight: bold; }
.badge-autorizada{background:#27ae60;color:#fff} .badge-erro{background:#e74c3c;color:#fff}
.badge-cancelada{background:#95a5a6;color:#fff} .badge-processando{background:#3498db;color:#fff}
.badge-enviada{background:#8e44ad;color:#fff} .badge-rascunho{background:#f39c12;color:#fff}
.modal-fundo { position:fixed; inset:0; background:rgba(0,0,0,.5); display:none; align-items:center; justify-content:center; padding:16px; z-index:1000; }
.modal { width:min(520px, 100%); background:#fff; border-radius:5px; box-shadow:0 8px 30px rgba(0,0,0,.25); }
.modal h2 { font-size:17px; padding:15px; border-bottom:1px solid #ddd; }
.modal-corpo { padding:15px; }
.modal-corpo p { margin-bottom:10px; color:#555; line-height:1.4; }
.modal textarea { width:100%; height:90px; padding:8px; border:1px solid #aaa; resize:vertical; }
.modal-rodape { display:flex; justify-content:flex-end; gap:8px; padding:0 15px 15px; }
.texto-secundario { color:#777; font-size:11px; margin-top:4px; }
</style>
</head>
<body>
<header>
  <h1>Historico de NFS-e</h1>
  <nav style="margin-top:6px"><a href="index.php">&larr; Relatorios</a><a href="fila_contas_receber.php">Fila Contas a Receber</a></nav>
</header>
<div class="container">
  <div class="abas">
    <button id="aba-emitidas" class="aba ativa" onclick="trocarAba('emitidas')">Emitidas</button>
    <button id="aba-canceladas" class="aba" onclick="trocarAba('canceladas')">Canceladas</button>
  </div>
  <div id="aviso-canceladas" class="aviso aviso-info" style="display:none">
    Reemitir apenas prepara um novo rascunho para revisao. A nota cancelada, seu numero e seus arquivos permanecem preservados nesta aba.
  </div>
  <div class="filtros">
    <div id="grupo-status">
      <label>Status</label>
      <select id="f-status">
        <option value="">Todos</option>
        <option value="autorizada">Autorizada</option>
        <option value="erro">Erro</option>
        <option value="processando">Processando</option>
        <option value="enviada">Enviada</option>
        <option value="rascunho">Rascunho</option>
      </select>
    </div>
    <div><label>Empresa</label><input type="text" id="f-empresa" placeholder="Nome da empresa"></div>
    <div><button class="btn btn-filtro" onclick="carregar()" title="Filtrar" aria-label="Filtrar"><i class="bi bi-search"></i></button></div>
    <div id="grupo-atualizar"><button class="btn btn-pdf" onclick="atualizarPendentes()" id="btn-pend" title="Atualizar pendentes" aria-label="Atualizar pendentes"><i class="bi bi-arrow-clockwise"></i></button></div>
    <div style="margin-left:auto"><span id="total-label" style="font-size:13px;color:#555"></span></div>
  </div>
  <div id="mensagem" class="aviso"></div>
  <table>
    <thead><tr>
      <th>Ref</th><th>Relatorio</th><th>Empresa</th><th>Competencia</th><th>Total</th>
      <th>Status</th><th>Numero NF</th><th id="cab-data">Criado</th><th>Acoes</th>
    </tr></thead>
    <tbody id="tbody"><tr><td colspan="9" style="text-align:center;padding:20px;color:#777">Carregando...</td></tr></tbody>
  </table>
</div>

<div id="modal-cancelamento" class="modal-fundo" role="dialog" aria-modal="true" aria-labelledby="titulo-cancelamento">
  <div class="modal">
    <h2 id="titulo-cancelamento">Cancelar NFS-e</h2>
    <div class="modal-corpo">
      <p id="texto-cancelamento"></p>
      <label for="justificativa-cancelar">Justificativa (15 a 255 caracteres)</label>
      <textarea id="justificativa-cancelar" maxlength="255"></textarea>
      <div id="cont-justificativa" class="texto-secundario">0/255</div>
    </div>
    <div class="modal-rodape">
      <button class="btn btn-fechar" onclick="fecharCancelamento()">Voltar</button>
      <button id="btn-confirmar-cancelamento" class="btn btn-cancelar" onclick="confirmarCancelamento()">Confirmar cancelamento</button>
    </div>
  </div>
</div>

<script>
let abaAtual = new URLSearchParams(window.location.search).get('aba') === 'canceladas' ? 'canceladas' : 'emitidas';
let refParaCancelar = '';

function esc(valor) {
  return String(valor == null ? '' : valor)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

function urlSegura(valor) {
  const url = String(valor || '');
  return /^https?:\/\//i.test(url) ? esc(url) : '';
}

function badge(status) {
  const s = String(status || 'rascunho');
  return `<span class="badge badge-${esc(s)}">${esc(s)}</span>`;
}

function mostrarMensagem(texto, tipo) {
  const el = document.getElementById('mensagem');
  el.className = 'aviso aviso-' + (tipo || 'info');
  el.textContent = texto;
}

function trocarAba(aba) {
  abaAtual = aba === 'canceladas' ? 'canceladas' : 'emitidas';
  document.getElementById('aba-emitidas').classList.toggle('ativa', abaAtual === 'emitidas');
  document.getElementById('aba-canceladas').classList.toggle('ativa', abaAtual === 'canceladas');
  document.getElementById('grupo-status').style.display = abaAtual === 'emitidas' ? 'block' : 'none';
  document.getElementById('grupo-atualizar').style.display = abaAtual === 'emitidas' ? 'block' : 'none';
  document.getElementById('aviso-canceladas').style.display = abaAtual === 'canceladas' ? 'block' : 'none';
  document.getElementById('cab-data').textContent = abaAtual === 'canceladas' ? 'Cancelada em' : 'Criado';
  history.replaceState(null, '', 'historico.php?aba=' + abaAtual);
  carregar();
}

function carregar() {
  const params = new URLSearchParams({ empresa: document.getElementById('f-empresa').value });
  if (abaAtual === 'emitidas') params.set('status', document.getElementById('f-status').value);
  const endpoint = abaAtual === 'canceladas' ? 'api/canceladas.php' : 'api/historico.php';
  const tb = document.getElementById('tbody');
  tb.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:20px;color:#777">Carregando...</td></tr>';

  fetch(endpoint + '?' + params)
    .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
    .then(resultado => {
      const resp = resultado.data;
      if (!resultado.ok || !resp.ok) throw new Error(resp.mensagem || 'Falha ao carregar');
      document.getElementById('total-label').textContent = resp.total + ' registro(s)';
      if (!resp.data || !resp.data.length) {
        tb.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:20px;color:#777">Nenhum registro.</td></tr>';
        return;
      }
      tb.innerHTML = resp.data.map(abaAtual === 'canceladas' ? linhaCancelada : linhaEmitida).join('');
    })
    .catch(erro => {
      tb.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:20px;color:#922b21">Erro ao carregar os registros.</td></tr>';
      mostrarMensagem(erro.message || 'Erro de conexao.', 'erro');
    });
}

function linhaEmitida(r) {
  const id = parseInt(r.id_relatorio, 10) || 0;
  const ref = esc(r.ref);
  const pdf = urlSegura(r.url_pdf);
  const podeCancelar = r.status === 'autorizada';
  return `<tr>
    <td>${ref}</td><td>${id}</td><td>${esc(r.empresa || '-')}</td><td>${esc(r.competencia || '-')}</td>
    <td>R$ ${parseFloat(r.valor_total || 0).toFixed(2).replace('.', ',')}</td>
    <td>${badge(r.status)}</td><td>${esc(r.numero_nfse || '-')}</td><td>${esc(r.criado_em || '-')}</td>
    <td><div class="acoes-cell">
      <a class="btn btn-ver" href="rascunho.php?id=${id}" title="Ver rascunho/nota" aria-label="Ver rascunho/nota"><i class="bi bi-eye"></i></a>
      ${pdf ? `<a class="btn btn-pdf" href="${pdf}" target="_blank" rel="noopener" title="Abrir PDF" aria-label="Abrir PDF"><i class="bi bi-file-earmark-pdf"></i></a>` : ''}
      <button class="btn btn-atualizar" onclick="atualizarUma('${ref}', this)" title="Atualizar status" aria-label="Atualizar status"><i class="bi bi-arrow-clockwise"></i></button>
      ${podeCancelar ? `<button class="btn btn-cancelar" onclick="abrirCancelamento('${ref}')" title="Cancelar NFS-e" aria-label="Cancelar NFS-e"><i class="bi bi-x-lg"></i></button>` : ''}
    </div></td>
  </tr>`;
}

function linhaCancelada(r) {
  const id = parseInt(r.id_relatorio, 10) || 0;
  const ref = esc(r.ref);
  const pdf = urlSegura(r.url_pdf);
  const podeReemitir = Number(r.pode_reemitir) === 1;
  const podeContinuar = Number(r.pode_continuar_reemissao) === 1;
  const reemitida = r.reemitida_em
    ? `<div class="texto-secundario">Nova tentativa: ${esc(r.nova_focus_ref || '-')}${r.status_tentativa_atual ? ` (${esc(r.status_tentativa_atual)})` : ''}</div>` : '';
  return `<tr>
    <td>${ref}<div class="texto-secundario">${esc(r.focus_ref || '')}</div></td>
    <td>${id}</td><td>${esc(r.empresa || '-')}</td><td>${esc(r.competencia || '-')}</td>
    <td>R$ ${parseFloat(r.valor_total || 0).toFixed(2).replace('.', ',')}</td>
    <td>${badge('cancelada')}${reemitida}</td><td>${esc(r.numero_nfse || '-')}</td><td>${esc(r.cancelada_em || '-')}</td>
    <td><div class="acoes-cell">
      ${pdf ? `<a class="btn btn-pdf" href="${pdf}" target="_blank" rel="noopener" title="Abrir PDF cancelado" aria-label="Abrir PDF cancelado"><i class="bi bi-file-earmark-pdf"></i></a>` : ''}
      ${podeReemitir ? `<button class="btn btn-reemitir" onclick="prepararReemissao('${ref}', this)" title="Preparar reemissao" aria-label="Preparar reemissao"><i class="bi bi-arrow-repeat"></i></button>` : ''}
      ${podeContinuar ? `<a class="btn btn-reemitir" href="rascunho.php?id=${id}" title="Continuar reemissao" aria-label="Continuar reemissao"><i class="bi bi-pencil-square"></i></a>` : ''}
    </div></td>
  </tr>`;
}

function atualizarUma(ref, btn) {
  if (btn) { btn.textContent = '…'; btn.disabled = true; }
  fetch('api/consultar_nfse.php?ref=' + encodeURIComponent(ref))
    .then(r => r.json())
    .then(() => carregar())
    .catch(() => {
      if (btn) { btn.innerHTML = '<i class="bi bi-arrow-clockwise"></i>'; btn.disabled = false; }
      mostrarMensagem('Erro de conexao ao atualizar a nota.', 'erro');
    });
}

function atualizarPendentes() {
  const btn = document.getElementById('btn-pend');
  btn.disabled = true; btn.textContent = '…';
  mostrarMensagem('Consultando a Focus para as notas pendentes...', 'info');
  fetch('api/atualizar_pendentes.php')
    .then(r => r.json())
    .then(resp => {
      btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrow-clockwise"></i>';
      if (!resp.ok) throw new Error(resp.mensagem || 'Erro ao atualizar pendentes');
      const s = resp.resumo;
      mostrarMensagem(
        `Verificadas ${resp.verificadas} nota(s). Autorizadas: ${s.autorizada}; erros: ${s.erro}; processando: ${s.processando}; canceladas: ${s.cancelada}; falhas: ${s.falha}.`,
        'sucesso'
      );
      carregar();
    })
    .catch(erro => {
      btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrow-clockwise"></i>';
      mostrarMensagem(erro.message || 'Erro de conexao.', 'erro');
    });
}

function abrirCancelamento(ref) {
  refParaCancelar = ref;
  document.getElementById('texto-cancelamento').textContent = `Voce esta cancelando ${ref}. A nota sera preservada na aba Canceladas.`;
  document.getElementById('justificativa-cancelar').value = '';
  document.getElementById('cont-justificativa').textContent = '0/255';
  document.getElementById('modal-cancelamento').style.display = 'flex';
  document.getElementById('justificativa-cancelar').focus();
}

function fecharCancelamento() {
  if (document.getElementById('btn-confirmar-cancelamento').disabled) return;
  document.getElementById('modal-cancelamento').style.display = 'none';
  refParaCancelar = '';
}

document.getElementById('justificativa-cancelar').addEventListener('input', function() {
  document.getElementById('cont-justificativa').textContent = this.value.length + '/255';
});

function confirmarCancelamento() {
  const justificativa = document.getElementById('justificativa-cancelar').value.trim();
  if (justificativa.length < 15 || justificativa.length > 255) {
    mostrarMensagem('A justificativa deve ter entre 15 e 255 caracteres.', 'erro');
    return;
  }
  if (!window.confirm('Confirma o cancelamento desta NFS-e na Focus?')) return;

  const btn = document.getElementById('btn-confirmar-cancelamento');
  btn.disabled = true; btn.textContent = 'Cancelando...';
  fetch('api/cancelar_nfse.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ref: refParaCancelar, justificativa })
  })
    .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
    .then(resultado => {
      if (!resultado.ok || !resultado.data.ok) throw new Error(resultado.data.mensagem || 'Falha ao cancelar');
      document.getElementById('modal-cancelamento').style.display = 'none';
      btn.disabled = false; btn.textContent = 'Confirmar cancelamento';
      mostrarMensagem(resultado.data.mensagem, 'sucesso');
      trocarAba('canceladas');
    })
    .catch(erro => {
      btn.disabled = false; btn.textContent = 'Confirmar cancelamento';
      mostrarMensagem(erro.message || 'Erro de conexao ao cancelar.', 'erro');
    });
}

function prepararReemissao(ref, btn) {
  if (!window.confirm('Preparar uma nova tentativa como rascunho? Nenhuma nota sera emitida agora.')) return;
  btn.disabled = true; btn.textContent = '…';
  fetch('api/reemitir_nfse.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ref })
  })
    .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
    .then(resultado => {
      if (!resultado.ok || !resultado.data.ok) throw new Error(resultado.data.mensagem || 'Falha ao preparar reemissao');
      window.location.href = 'rascunho.php?id=' + encodeURIComponent(resultado.data.id_relatorio);
    })
    .catch(erro => {
      btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrow-repeat"></i>';
      mostrarMensagem(erro.message || 'Erro de conexao ao preparar reemissao.', 'erro');
    });
}

trocarAba(abaAtual);
</script>
</body>
</html>
