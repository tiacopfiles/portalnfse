<?php header('Content-Type: text/html; charset=utf-8'); ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<title>Configuracao NFS-e</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: Arial, sans-serif; font-size: 14px; background: #f0f0f0; }
header { background: #2c3e50; color: #fff; padding: 12px 20px; }
header h1 { font-size: 18px; }
nav a { color: #aed6f1; margin-right: 16px; text-decoration: none; font-size: 13px; }
.container { max-width: 800px; margin: 20px auto; padding: 0 10px; }
.card { background: #fff; border: 1px solid #ccc; padding: 16px; margin-bottom: 16px; }
.card h2 { font-size: 15px; border-bottom: 2px solid #2c3e50; padding-bottom: 6px; margin-bottom: 12px; color: #2c3e50; }
.alerta { padding: 12px; border-radius: 3px; margin-bottom: 12px; }
.alerta-sucesso { background: #d5f5e3; border: 1px solid #27ae60; }
.alerta-erro    { background: #fadbd8; border: 1px solid #e74c3c; }
table { width: 100%; border-collapse: collapse; }
td, th { padding: 8px 10px; border-bottom: 1px solid #e0e0e0; font-size: 13px; text-align: left; }
th { background: #ecf0f1; }
.ok  { color: #27ae60; font-weight: bold; }
.nok { color: #e74c3c; font-weight: bold; }
button { padding: 8px 18px; background: #2c3e50; color: #fff; border: none; cursor: pointer; margin-top: 10px; }
</style>
</head>
<body>
<header>
  <h1>Configuracao e Diagnostico NFS-e</h1>
  <nav style="margin-top:6px"><a href="index.php">&larr; Voltar</a></nav>
</header>
<div class="container">
<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/focus.php';
require_once __DIR__ . '/config/emitentes.php';

$erros = array();
$infos = array();

try {
    $pdo = getDB();
    $infos[] = array('item' => 'Conexao MySQL (' . DB_HOST . '/' . DB_NAME . ')', 'status' => 'ok', 'detalhe' => 'Conectado');

    // Tabelas de origem (somente leitura) do sistema fechamento
    $origem = array('sol_relatorios', 'sol_empresas', 'sol_lancamentos', 'sol_detalhes_lancamentos');
    foreach ($origem as $t) {
        $st = $pdo->query("SHOW TABLES LIKE '" . $t . "'");
        $existe = $st->rowCount() > 0;
        $infos[] = array('item' => "Origem (leitura): $t", 'status' => $existe ? 'ok' : 'nok', 'detalhe' => $existe ? 'Encontrada' : 'NAO encontrada — verifique o banco');
        if (!$existe) $erros[] = "Tabela de origem '$t' nao existe.";
    }

    // Tabelas proprias do NFS-e (criadas por este sistema)
    $proprias = array('nfse_emissoes', 'nfse_canceladas', 'nfse_ibge_cache');
    foreach ($proprias as $t) {
        $st = $pdo->query("SHOW TABLES LIKE '" . $t . "'");
        $existe = $st->rowCount() > 0;
        $infos[] = array('item' => "Controle NFS-e: $t", 'status' => $existe ? 'ok' : 'nok', 'detalhe' => $existe ? 'Existe' : 'NAO EXISTE — clique em Executar SQL abaixo');
        if (!$existe) $erros[] = "Tabela '$t' nao existe — execute o SQL.";
    }
} catch (Exception $e) {
    $infos[] = array('item' => 'Conexao MySQL', 'status' => 'nok', 'detalhe' => $e->getMessage());
    $erros[] = 'Banco de dados inacessivel: ' . $e->getMessage();
}

$infos[] = array('item' => 'Ambiente Focus', 'status' => 'ok', 'detalhe' => FOCUS_AMBIENTE);

// Diagnostico por empresa emissora
foreach (getEmitentes() as $codigo => $e) {
    $tk = getTokenEmitente($e);
    $tokenOk = ($tk !== '');
    $infos[] = array('item' => "Emitente $codigo: token (" . FOCUS_AMBIENTE . ')', 'status' => $tokenOk ? 'ok' : 'nok', 'detalhe' => $tokenOk ? 'Configurado' : 'SEM token para este ambiente');
    if (!$tokenOk) $erros[] = "Emitente $codigo sem token para o ambiente " . FOCUS_AMBIENTE . '.';

    $cnpjOk = strlen(preg_replace('/\D/', '', $e['cnpj'])) === 14;
    $infos[] = array('item' => "Emitente $codigo: CNPJ", 'status' => $cnpjOk ? 'ok' : 'nok', 'detalhe' => $cnpjOk ? $e['cnpj'] : 'CNPJ invalido');
    if (!$cnpjOk) $erros[] = "Emitente $codigo com CNPJ invalido.";

    $ibgeOk = strlen($e['codigo_municipio']) === 7;
    $infos[] = array('item' => "Emitente $codigo: IBGE municipio", 'status' => $ibgeOk ? 'ok' : 'nok', 'detalhe' => $ibgeOk ? $e['codigo_municipio'] : 'PREENCHER em config/emitentes.php');
    if (!$ibgeOk) $erros[] = "Emitente $codigo sem codigo IBGE do municipio.";
}

// Diagnostico do catalogo fiscal (config/servicos_fiscais.php)
require_once __DIR__ . '/config/servicos_fiscais.php';
foreach (catalogoServicos() as $chave => $cfg) {
    $itemOk = ($cfg['item_lista_servico'] !== '');
    $nbsInfo = ($cfg['codigo_nbs'] !== '') ? $cfg['codigo_nbs'] : '(sem NBS)';
    $detalhe = $itemOk
        ? ('LC ' . $cfg['item_lista_servico'] . ' / DEISS ' . $cfg['codigo_tributario_municipio'] . ' / NBS ' . $nbsInfo)
        : 'PREENCHER item LC116 em config/servicos_fiscais.php';
    $infos[] = array('item' => "Servico: " . $cfg['rotulo'], 'status' => $itemOk ? 'ok' : 'nok', 'detalhe' => $detalhe);
    if (!$itemOk) $erros[] = "Servico '" . $cfg['rotulo'] . "' sem item LC116 configurado.";
}
?>

<?php if (!empty($erros)): ?>
<div class="alerta alerta-erro">
  <strong>Pendencias:</strong><ul style="margin-top:6px">
  <?php foreach ($erros as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php else: ?>
<div class="alerta alerta-sucesso"><strong>Sistema configurado corretamente. Pronto para uso.</strong></div>
<?php endif; ?>

<div class="card">
  <h2>Diagnostico do Sistema</h2>
  <table>
    <tr><th>Item</th><th>Status</th><th>Detalhe</th></tr>
    <?php foreach ($infos as $i): ?>
    <tr>
      <td><?= htmlspecialchars($i['item']) ?></td>
      <td class="<?= $i['status'] ?>"><?= $i['status'] === 'ok' ? 'OK' : 'ERRO' ?></td>
      <td><?= htmlspecialchars($i['detalhe']) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card">
  <h2>Criar tabelas de controle</h2>
  <p style="margin-bottom:10px;font-size:13px">Cria APENAS as tabelas de controle NFS-e (incluindo o historico de canceladas). NAO altera nenhuma tabela do fechamento (sol_*).</p>
  <form method="post">
    <button name="executar_sql" type="submit">Executar sql/setup.sql</button>
  </form>
  <?php
  if (isset($_POST['executar_sql'])) {
      try {
          // Reabre a conexao aqui (nao depende do $pdo do bloco de diagnostico,
          // que pode nao existir se a conexao falhou acima)
          $pdoExec = getDB();
          $sql = file_get_contents(__DIR__ . '/sql/setup.sql');
          $stmts = array_filter(array_map('trim', explode(';', $sql)));
          foreach ($stmts as $stmt) {
              if ($stmt !== '') $pdoExec->exec($stmt);
          }
          echo '<div class="alerta alerta-sucesso" style="margin-top:10px">SQL executado. <a href="config_setup.php">Recarregar diagnostico</a></div>';
      } catch (Exception $ex) {
          echo '<div class="alerta alerta-erro" style="margin-top:10px">Erro: ' . htmlspecialchars($ex->getMessage()) . '</div>';
      }
  }
  ?>
</div>

<div class="card">
  <h2>Arquivos de Configuracao</h2>
  <table>
    <tr><th>Arquivo</th><th>Conteudo</th></tr>
    <tr><td>config/focus.php</td><td>Ambiente (homologacao/producao) e webhook</td></tr>
    <tr><td>config/emitentes.php</td><td>ACOP e GLOBAL: tokens, CNPJ, IM, IBGE, item LC 116, aliquota</td></tr>
    <tr><td>config/db.php</td><td>Banco solicitacoesnovo (somente leitura das tabelas sol_*)</td></tr>
  </table>
</div>

</div>
</body>
</html>
