<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$verTodos = can('ver_todos');

$abas = [
    'ativos'      => ['Em andamento', "e.status = 'ativo'"],
    'atrasados'   => ['Atrasados', "e.status = 'ativo' AND e.prazo_devolucao < CURDATE()"],
    'solicitados' => ['Solicitações', "e.status = 'solicitado'"],
    'devolvidos'  => ['Devolvidos', "e.status = 'devolvido'"],
    'encerrados'  => ['Recusados/cancelados', "e.status IN ('recusado','cancelado')"],
    'todos'       => ['Todos', '1 = 1'],
];
$aba = get('aba');
if ($aba === '') {
    $temPendentes = can('operar_emprestimos')
        && (int) db()->query("SELECT COUNT(*) FROM emprestimos WHERE status = 'solicitado'")->fetchColumn() > 0;
    $aba = $temPendentes ? 'solicitados' : 'ativos';
}
if (!isset($abas[$aba])) $aba = 'ativos';

$base = [];
$params = [];
if (!$verTodos) {
    $base[] = 'e.usuario_id = ?';
    $params[] = (int) $u['id'];
}
$q = get('q');
if ($q !== '') {
    $base[] = '(m.nome LIKE ? OR m.codigo LIKE ? OR u.nome LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}

// contagem por aba
$contagens = [];
foreach ($abas as $k => [, $cond]) {
    $w = array_merge($base, [$cond]);
    $st = db()->prepare('SELECT COUNT(*) FROM emprestimos e JOIN materiais m ON m.id = e.material_id JOIN usuarios u ON u.id = e.usuario_id WHERE ' . implode(' AND ', $w));
    $st->execute($params);
    $contagens[$k] = (int) $st->fetchColumn();
}

$where = 'WHERE ' . implode(' AND ', array_merge($base, [$abas[$aba][1]]));
[$pagina, $paginas, $offset, $porPagina] = paginar($contagens[$aba], 25);
$ordem = in_array($aba, ['ativos', 'atrasados'], true) ? 'e.prazo_devolucao ASC' : 'e.id DESC';

$st = db()->prepare(
    "SELECT e.*, m.nome AS material, m.codigo, u.nome AS usuario, u.setor
     FROM emprestimos e JOIN materiais m ON m.id = e.material_id JOIN usuarios u ON u.id = e.usuario_id
     $where ORDER BY $ordem LIMIT $porPagina OFFSET $offset"
);
$st->execute($params);
$lista = $st->fetchAll();

$title = $verTodos ? 'Empréstimos' : 'Meus empréstimos';
$acoesTopo = '<a class="btn" href="emprestimo_form.php">' . icon('plus') . (can('operar_emprestimos') ? 'Novo empréstimo' : 'Solicitar material') . '</a>';
require __DIR__ . '/includes/header.php';
?>
<nav class="tabs">
    <?php foreach ($abas as $k => [$rotulo]): ?>
        <a href="?<?= e(http_build_query(['aba' => $k, 'q' => $q])) ?>" class="<?= $aba === $k ? 'active' : '' ?>"><?= e($rotulo) ?><em><?= $contagens[$k] ?></em></a>
    <?php endforeach; ?>
</nav>
<div class="card">
    <form class="filters" method="get">
        <input type="hidden" name="aba" value="<?= e($aba) ?>">
        <div style="flex:3 1 260px"><label>Buscar</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="Material, código<?= $verTodos ? ' ou pessoa' : '' ?>"></div>
        <div style="flex:0"><button class="btn btn-light"><?= icon('search') ?>Buscar</button></div>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr>
                <th>#</th><th>Material</th><?php if ($verTodos): ?><th>Com</th><?php endif; ?>
                <th class="num">Qtd.</th><th class="hide-sm">Retirada</th><th>Prazo</th><th>Situação</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($lista as $e): [$lbl, $cls] = status_emprestimo($e); ?>
                <tr>
                    <td class="sub"><?= (int) $e['id'] ?></td>
                    <td><strong><?= e($e['material']) ?></strong><small><?= e($e['codigo']) ?></small></td>
                    <?php if ($verTodos): ?><td><?= e($e['usuario']) ?><small><?= e($e['setor'] ?: '') ?></small></td><?php endif; ?>
                    <td class="num"><?= (int) $e['quantidade'] ?></td>
                    <td class="hide-sm nowrap"><?= $e['data_retirada'] ? fmt_dt($e['data_retirada']) : '<span class="sub">pedido em ' . fmt_d($e['data_solicitacao']) . '</span>' ?></td>
                    <td class="nowrap"><?= fmt_d($e['prazo_devolucao']) ?>
                        <?php if ($e['status'] === 'ativo' && $e['prazo_devolucao'] < date('Y-m-d')): ?><small style="color:var(--danger)"><?= dias_atraso($e['prazo_devolucao']) ?> dia(s) de atraso</small><?php endif; ?>
                        <?php if ($e['status'] === 'devolvido'): ?><small>devolvido <?= fmt_d($e['data_devolucao']) ?></small><?php endif; ?>
                    </td>
                    <td><?= badge($lbl, $cls) ?></td>
                    <td><a class="btn btn-sm btn-outline" href="emprestimo_ver.php?id=<?= (int) $e['id'] ?>">
                        <?= can('operar_emprestimos') && in_array($e['status'], ['ativo', 'solicitado'], true) ? ($e['status'] === 'ativo' ? 'Devolver' : 'Analisar') : 'Abrir' ?></a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$lista): ?><tr><td colspan="8" class="empty">Nada por aqui.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= links_paginacao($pagina, $paginas) ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
