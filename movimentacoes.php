<?php
require __DIR__ . '/includes/bootstrap.php';
require_can('ver_todos');

$tipo = get('tipo');
$materialId = (int) get('material_id');
$de = get('de');
$ate = get('ate');
$q = get('q');

$where = [];
$params = [];
if (isset(TIPOS_MOV[$tipo])) { $where[] = 'mv.tipo = ?'; $params[] = $tipo; }
if ($materialId) { $where[] = 'mv.material_id = ?'; $params[] = $materialId; }
if (data_valida($de)) { $where[] = 'mv.criado_em >= ?'; $params[] = $de . ' 00:00:00'; }
if (data_valida($ate)) { $where[] = 'mv.criado_em <= ?'; $params[] = $ate . ' 23:59:59'; }
if ($q !== '') {
    $where[] = '(mv.descricao LIKE ? OR m.nome LIKE ? OR m.codigo LIKE ? OR u.nome LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = 'FROM movimentacoes mv LEFT JOIN materiais m ON m.id = mv.material_id LEFT JOIN usuarios u ON u.id = mv.usuario_id';

if (get('export') === 'csv') {
    $st = db()->prepare("SELECT mv.criado_em, mv.tipo, m.codigo, m.nome, mv.quantidade, mv.descricao, u.nome AS usuario, mv.emprestimo_id
                         $from $sqlWhere ORDER BY mv.criado_em DESC, mv.id DESC");
    $st->execute($params);
    $linhas = array_map(fn($r) => [fmt_dt($r['criado_em']), TIPOS_MOV[$r['tipo']] ?? $r['tipo'], $r['codigo'], $r['nome'],
        $r['quantidade'], $r['descricao'], $r['usuario'], $r['emprestimo_id']], $st->fetchAll());
    csv_download('minos-historico-' . date('Ymd') . '.csv',
        ['Data', 'Tipo', 'Código', 'Material', 'Quantidade', 'Descrição', 'Usuário', 'Empréstimo'], $linhas);
}

$st = db()->prepare("SELECT COUNT(*) $from $sqlWhere");
$st->execute($params);
[$pagina, $paginas, $offset, $porPagina] = paginar((int) $st->fetchColumn(), 30);

$st = db()->prepare("SELECT mv.*, m.nome AS material, m.codigo, u.nome AS usuario $from $sqlWhere
                     ORDER BY mv.criado_em DESC, mv.id DESC LIMIT $porPagina OFFSET $offset");
$st->execute($params);
$movs = $st->fetchAll();

$materiais = db()->query('SELECT id, nome, codigo FROM materiais ORDER BY nome')->fetchAll();

$title = 'Histórico de movimentações';
$acoesTopo = '<a class="btn btn-outline" href="?' . e(http_build_query(array_merge($_GET, ['export' => 'csv']))) . '">' . icon('download') . 'Exportar CSV</a>';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
    <form class="filters" method="get">
        <div style="flex:2 1 200px"><label>Buscar</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="Descrição, material ou usuário"></div>
        <div><label>Tipo</label><select name="tipo"><option value="">Todos</option>
            <?php foreach (TIPOS_MOV as $k => $v): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
        <div><label>Material</label><select name="material_id"><option value="">Todos</option>
            <?php foreach ($materiais as $m): ?><option value="<?= (int) $m['id'] ?>" <?= $materialId === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['nome']) ?></option><?php endforeach; ?></select></div>
        <div><label>De</label><input type="date" name="de" value="<?= e($de) ?>"></div>
        <div><label>Até</label><input type="date" name="ate" value="<?= e($ate) ?>"></div>
        <div style="flex:0"><button class="btn btn-light"><?= icon('search') ?>Filtrar</button></div>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Data</th><th>Tipo</th><th>Material</th><th>Descrição</th><th class="num">Qtd.</th><th class="hide-sm">Por</th></tr></thead>
            <tbody>
            <?php foreach ($movs as $mv): ?>
                <tr>
                    <td class="nowrap"><?= fmt_dt($mv['criado_em']) ?></td>
                    <td><span class="badge badge-<?= in_array($mv['tipo'], ['extravio', 'recusa'], true) ? 'danger-soft' : ($mv['tipo'] === 'devolucao' ? 'ok' : ($mv['tipo'] === 'ajuste' ? 'warn' : 'info')) ?>"><?= e(TIPOS_MOV[$mv['tipo']] ?? $mv['tipo']) ?></span></td>
                    <td><?php if ($mv['material_id']): ?><a href="material_ver.php?id=<?= (int) $mv['material_id'] ?>"><?= e($mv['material']) ?></a><small><?= e($mv['codigo']) ?></small><?php else: ?>—<?php endif; ?></td>
                    <td><?= $mv['emprestimo_id'] ? '<a href="emprestimo_ver.php?id=' . (int) $mv['emprestimo_id'] . '">' . e($mv['descricao']) . '</a>' : e($mv['descricao']) ?></td>
                    <td class="num"><?= $mv['quantidade'] > 0 ? '+' : '' ?><?= (int) $mv['quantidade'] ?></td>
                    <td class="hide-sm"><?= e($mv['usuario'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$movs): ?><tr><td colspan="6" class="empty">Nenhuma movimentação encontrada.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= links_paginacao($pagina, $paginas) ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
