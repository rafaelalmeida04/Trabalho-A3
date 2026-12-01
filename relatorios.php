<?php
require __DIR__ . '/includes/bootstrap.php';
require_can('ver_relatorios');
$pdo = db();

$de = get('de');
$ate = get('ate');
if (!data_valida($de)) $de = date('Y-m-d', strtotime('-30 days'));
if (!data_valida($ate)) $ate = date('Y-m-d');
if ($de > $ate) [$de, $ate] = [$ate, $de];
$ini = $de . ' 00:00:00';
$fim = $ate . ' 23:59:59';

/* Exportação detalhada de empréstimos do período */
if (get('export') === 'emprestimos') {
    $st = $pdo->prepare(
        "SELECT e.id, m.codigo, m.nome AS material, u.nome AS usuario, u.setor, e.quantidade, e.status,
                e.data_solicitacao, e.data_retirada, e.prazo_devolucao, e.data_devolucao, e.qtd_extraviada
         FROM emprestimos e JOIN materiais m ON m.id = e.material_id JOIN usuarios u ON u.id = e.usuario_id
         WHERE e.data_solicitacao BETWEEN ? AND ? OR e.data_retirada BETWEEN ? AND ?
         ORDER BY e.id"
    );
    $st->execute([$ini, $fim, $ini, $fim]);
    $linhas = array_map(function ($r) {
        [$lbl] = status_emprestimo($r);
        return [$r['id'], $r['codigo'], $r['material'], $r['usuario'], $r['setor'], $r['quantidade'], $lbl,
            fmt_dt($r['data_solicitacao']), fmt_dt($r['data_retirada']), fmt_d($r['prazo_devolucao']),
            fmt_dt($r['data_devolucao']), $r['qtd_extraviada']];
    }, $st->fetchAll());
    csv_download("minos-emprestimos-$de-a-$ate.csv",
        ['#', 'Código', 'Material', 'Usuário', 'Setor', 'Qtd.', 'Situação', 'Solicitação', 'Retirada', 'Prazo', 'Devolução', 'Extraviadas'], $linhas);
}

/* Indicadores de resultado (Canvas de Produto) */
$st = $pdo->prepare('SELECT COUNT(*) AS qtd, COALESCE(SUM(quantidade),0) AS unidades FROM emprestimos WHERE data_retirada BETWEEN ? AND ?');
$st->execute([$ini, $fim]);
$retiradas = $st->fetch();

$st = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(DATE(data_devolucao) <= prazo_devolucao), 0) AS no_prazo,
            COALESCE(SUM(qtd_extraviada), 0) AS extraviadas,
            COALESCE(SUM(quantidade), 0) AS unidades,
            AVG(" . sql_horas('data_retirada', 'data_devolucao') . ") / 24 AS media_dias
     FROM emprestimos WHERE status = 'devolvido' AND data_devolucao BETWEEN ? AND ?"
);
$st->execute([$ini, $fim]);
$dev = $st->fetch();
$taxaPrazo = $dev['total'] > 0 ? $dev['no_prazo'] / $dev['total'] * 100 : null;
$taxaPerda = $dev['unidades'] > 0 ? $dev['extraviadas'] / $dev['unidades'] * 100 : null;

$st = $pdo->prepare(
    "SELECT AVG(" . sql_minutos('data_solicitacao', 'data_retirada') . ") FROM emprestimos
     WHERE via_solicitacao = 1 AND data_retirada IS NOT NULL AND data_retirada BETWEEN ? AND ?"
);
$st->execute([$ini, $fim]);
$tempoAtendimento = $st->fetchColumn();

$atrasoAtual = $pdo->query(
    "SELECT COUNT(*) AS qtd, COALESCE(SUM(quantidade),0) AS unidades, COALESCE(AVG(" . sql_dias('prazo_devolucao', 'CURDATE()') . "),0) AS media
     FROM emprestimos WHERE status = 'ativo' AND prazo_devolucao < CURDATE()"
)->fetch();

$st = $pdo->prepare(
    "SELECT COUNT(*) AS ajustes, COALESCE(SUM(ABS(quantidade)),0) AS divergencia
     FROM movimentacoes WHERE tipo = 'ajuste' AND criado_em BETWEEN ? AND ?"
);
$st->execute([$ini, $fim]);
$ajustes = $st->fetch();
$totalMat = (int) $pdo->query('SELECT COUNT(*) FROM materiais WHERE ativo = 1')->fetchColumn();
$st = $pdo->prepare("SELECT COUNT(DISTINCT material_id) FROM movimentacoes WHERE tipo = 'ajuste' AND criado_em BETWEEN ? AND ?");
$st->execute([$ini, $fim]);
$matComAjuste = (int) $st->fetchColumn();
$precisao = $totalMat > 0 ? ($totalMat - $matComAjuste) / $totalMat * 100 : null;

/* Rankings */
$st = $pdo->prepare(
    "SELECT m.id, m.nome, COUNT(*) AS qtd, SUM(e.quantidade) AS unidades
     FROM emprestimos e JOIN materiais m ON m.id = e.material_id
     WHERE e.data_retirada BETWEEN ? AND ? GROUP BY m.id, m.nome ORDER BY qtd DESC, unidades DESC LIMIT 8"
);
$st->execute([$ini, $fim]);
$topMateriais = $st->fetchAll();

$st = $pdo->prepare(
    "SELECT u.id, u.nome, u.setor,
            SUM(e.status = 'ativo' AND e.prazo_devolucao < CURDATE()) AS atrasados_agora,
            SUM(e.status = 'devolvido' AND DATE(e.data_devolucao) > e.prazo_devolucao) AS devolvidos_atrasados,
            SUM(e.qtd_extraviada) AS extraviadas
     FROM emprestimos e JOIN usuarios u ON u.id = e.usuario_id
     WHERE e.data_retirada BETWEEN ? AND ? OR (e.status = 'ativo' AND e.prazo_devolucao < CURDATE())
     GROUP BY u.id, u.nome, u.setor
     HAVING atrasados_agora + devolvidos_atrasados + extraviadas > 0
     ORDER BY atrasados_agora + devolvidos_atrasados DESC, extraviadas DESC LIMIT 8"
);
$st->execute([$ini, $fim]);
$ocorrencias = $st->fetchAll();

$st = $pdo->prepare(
    "SELECT COALESCE(m.categoria, 'Sem categoria') AS cat, COUNT(*) AS qtd
     FROM emprestimos e JOIN materiais m ON m.id = e.material_id
     WHERE e.data_retirada BETWEEN ? AND ? GROUP BY cat ORDER BY qtd DESC"
);
$st->execute([$ini, $fim]);
$porCategoria = $st->fetchAll();

$st = $pdo->prepare(
    "SELECT DATE(data_retirada) AS dia, COUNT(*) AS qtd FROM emprestimos
     WHERE data_retirada BETWEEN ? AND ? GROUP BY dia ORDER BY dia"
);
$st->execute([$ini, $fim]);
$porDia = $st->fetchAll(PDO::FETCH_KEY_PAIR);

function fmt_pct(?float $v): string { return $v === null ? '—' : fmt_num($v, 1) . '%'; }
function fmt_tempo($min): string
{
    if ($min === null || $min === false) return '—';
    $min = (float) $min;
    if ($min < 60) return fmt_num($min) . ' min';
    if ($min < 60 * 48) return fmt_num($min / 60, 1) . ' h';
    return fmt_num($min / 1440, 1) . ' dias';
}

$title = 'Relatórios e indicadores';
$acoesTopo = '<a class="btn btn-outline" href="?' . e(http_build_query(['de' => $de, 'ate' => $ate, 'export' => 'emprestimos'])) . '">'
    . icon('download') . 'Exportar empréstimos</a>'
    . '<button class="btn btn-light" onclick="window.print()">Imprimir</button>';
require __DIR__ . '/includes/header.php';
?>
<form class="filters card" method="get" style="padding:16px 20px">
    <div><label>De</label><input type="date" name="de" value="<?= e($de) ?>"></div>
    <div><label>Até</label><input type="date" name="ate" value="<?= e($ate) ?>"></div>
    <div style="flex:0"><button class="btn"><?= icon('search') ?>Aplicar</button></div>
    <div class="actions" style="flex:2 1 260px">
        <a class="btn btn-sm btn-light" href="?de=<?= date('Y-m-d', strtotime('-7 days')) ?>&ate=<?= date('Y-m-d') ?>">7 dias</a>
        <a class="btn btn-sm btn-light" href="?de=<?= date('Y-m-d', strtotime('-30 days')) ?>&ate=<?= date('Y-m-d') ?>">30 dias</a>
        <a class="btn btn-sm btn-light" href="?de=<?= date('Y-m-01') ?>&ate=<?= date('Y-m-d') ?>">Este mês</a>
        <a class="btn btn-sm btn-light" href="?de=<?= date('Y-01-01') ?>&ate=<?= date('Y-m-d') ?>">Este ano</a>
    </div>
</form>

<p class="sub" style="margin:-6px 0 14px">Período: <?= fmt_d($de) ?> a <?= fmt_d($ate) ?></p>

<div class="stats">
    <div class="stat"><span>Empréstimos realizados</span><strong><?= (int) $retiradas['qtd'] ?></strong><small><?= (int) $retiradas['unidades'] ?> unidade(s) retiradas</small></div>
    <div class="stat ok"><span>Devolução no prazo</span><strong><?= fmt_pct($taxaPrazo) ?></strong><small><?= (int) $dev['no_prazo'] ?> de <?= (int) $dev['total'] ?> devoluções</small></div>
    <div class="stat <?= $dev['extraviadas'] > 0 ? 'danger' : 'ok' ?>"><span>Perdas (extravios)</span><strong><?= (int) $dev['extraviadas'] ?></strong><small>taxa de perda <?= fmt_pct($taxaPerda) ?></small></div>
    <div class="stat <?= $atrasoAtual['qtd'] > 0 ? 'danger' : 'ok' ?>"><span>Atrasos agora</span><strong><?= (int) $atrasoAtual['qtd'] ?></strong><small>média de <?= fmt_num($atrasoAtual['media'], 1) ?> dia(s) de atraso</small></div>
    <div class="stat"><span>Tempo de atendimento</span><strong><?= fmt_tempo($tempoAtendimento) ?></strong><small>da solicitação à retirada</small></div>
    <div class="stat"><span>Duração média</span><strong><?= $dev['media_dias'] === null ? '—' : fmt_num($dev['media_dias'], 1) . ' d' ?></strong><small>tempo com o material</small></div>
    <div class="stat <?= $ajustes['ajustes'] > 0 ? 'warn' : 'ok' ?>"><span>Precisão do estoque</span><strong><?= fmt_pct($precisao) ?></strong><small><?= (int) $ajustes['ajustes'] ?> ajuste(s), divergência de <?= (int) $ajustes['divergencia'] ?> un.</small></div>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>Materiais mais emprestados</h2>
        <?php if (!$topMateriais): ?><p class="sub">Sem empréstimos no período.</p><?php endif; ?>
        <div class="bars">
            <?php $max = max(array_column($topMateriais, 'qtd') ?: [1]); foreach ($topMateriais as $t): ?>
                <div class="bar-row"><a class="label" href="material_ver.php?id=<?= (int) $t['id'] ?>"><?= e($t['nome']) ?></a>
                    <div class="track"><i style="width:<?= round($t['qtd'] / $max * 100) ?>%"></i></div><b><?= (int) $t['qtd'] ?></b></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card">
        <h2>Empréstimos por categoria</h2>
        <?php if (!$porCategoria): ?><p class="sub">Sem empréstimos no período.</p><?php endif; ?>
        <div class="bars">
            <?php $max = max(array_column($porCategoria, 'qtd') ?: [1]); foreach ($porCategoria as $c): ?>
                <div class="bar-row"><span class="label"><?= e($c['cat']) ?></span>
                    <div class="track"><i style="width:<?= round($c['qtd'] / $max * 100) ?>%"></i></div><b><?= (int) $c['qtd'] ?></b></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card">
        <h2>Ocorrências por pessoa</h2>
        <?php if (!$ocorrencias): ?><p class="sub">Nenhum atraso ou perda no período. 👏</p><?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Pessoa</th><th class="num">Atrasado agora</th><th class="num">Devolveu atrasado</th><th class="num">Extraviou</th></tr></thead>
            <tbody>
            <?php foreach ($ocorrencias as $o): ?>
                <tr><td><?= e($o['nome']) ?><small><?= e($o['setor'] ?: '') ?></small></td>
                    <td class="num"><?= (int) $o['atrasados_agora'] ?></td>
                    <td class="num"><?= (int) $o['devolvidos_atrasados'] ?></td>
                    <td class="num"><?= (int) $o['extraviadas'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
    <div class="card">
        <h2>Retiradas por dia</h2>
        <?php if (!$porDia): ?><p class="sub">Sem retiradas no período.</p><?php else: ?>
        <div class="bars">
            <?php $max = max($porDia); foreach ($porDia as $dia => $qtd): ?>
                <div class="bar-row" style="grid-template-columns:90px 1fr 36px"><span class="label"><?= fmt_d($dia) ?></span>
                    <div class="track"><i style="width:<?= round($qtd / $max * 100) ?>%"></i></div><b><?= (int) $qtd ?></b></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
