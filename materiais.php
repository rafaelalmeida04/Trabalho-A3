<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$q = get('q');
$categoria = get('categoria');
$disp = get('disp');
$mostrarInativos = can('gerenciar_materiais') && get('inativos') === '1';

$where = [$mostrarInativos ? 'm.ativo = 0' : 'm.ativo = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(m.nome LIKE ? OR m.codigo LIKE ? OR m.descricao LIKE ? OR m.localizacao LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($categoria !== '') {
    $where[] = 'm.categoria = ?';
    $params[] = $categoria;
}
if ($disp === 'sim') $where[] = 'm.quantidade_disponivel > 0';
if ($disp === 'nao') $where[] = 'm.quantidade_disponivel = 0';
$sqlWhere = 'WHERE ' . implode(' AND ', $where);

$st = db()->prepare("SELECT COUNT(*) FROM materiais m $sqlWhere");
$st->execute($params);
[$pagina, $paginas, $offset, $porPagina] = paginar((int) $st->fetchColumn(), 25);

$st = db()->prepare("SELECT m.* FROM materiais m $sqlWhere ORDER BY m.nome LIMIT $porPagina OFFSET $offset");
$st->execute($params);
$materiais = $st->fetchAll();

if (get('export') === 'csv' && can('ver_todos')) {
    $st = db()->prepare("SELECT m.codigo, m.nome, m.categoria, m.localizacao, m.quantidade_total, m.quantidade_disponivel,
                                m.quantidade_total - m.quantidade_disponivel FROM materiais m $sqlWhere ORDER BY m.nome");
    $st->execute($params);
    csv_download('minos-materiais-' . date('Ymd') . '.csv',
        ['Código', 'Nome', 'Categoria', 'Localização', 'Total', 'Disponível', 'Emprestado'], $st->fetchAll());
}

$categorias = db()->query("SELECT DISTINCT categoria FROM materiais WHERE categoria IS NOT NULL AND categoria <> '' ORDER BY categoria")
    ->fetchAll(PDO::FETCH_COLUMN);

$title = 'Materiais';
$acoesTopo = '';
if (can('ver_todos')) {
    $acoesTopo .= '<a class="btn btn-outline" href="?' . e(http_build_query(array_merge($_GET, ['export' => 'csv']))) . '">' . icon('download') . 'CSV</a>';
}
if (can('gerenciar_materiais')) {
    $acoesTopo .= '<a class="btn" href="material_form.php">' . icon('plus') . 'Novo material</a>';
}
require __DIR__ . '/includes/header.php';
?>
<div class="card">
    <form class="filters" method="get">
        <div style="flex:2 1 240px"><label>Buscar</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nome, código, descrição ou local"></div>
        <div><label>Categoria</label>
            <select name="categoria"><option value="">Todas</option>
                <?php foreach ($categorias as $c): ?><option <?= $categoria === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Disponibilidade</label>
            <select name="disp">
                <option value="">Todas</option>
                <option value="sim" <?= $disp === 'sim' ? 'selected' : '' ?>>Disponíveis</option>
                <option value="nao" <?= $disp === 'nao' ? 'selected' : '' ?>>Esgotados</option>
            </select></div>
        <?php if (can('gerenciar_materiais')): ?>
        <div style="flex:0 0 auto"><label class="check" style="margin-bottom:10px"><input type="checkbox" name="inativos" value="1" <?= $mostrarInativos ? 'checked' : '' ?>> Inativos</label></div>
        <?php endif; ?>
        <div style="flex:0"><button class="btn btn-light"><?= icon('search') ?>Filtrar</button></div>
    </form>

    <div class="table-wrap">
        <table>
            <thead><tr>
                <th>Material</th><th class="hide-sm">Categoria</th><th class="hide-sm">Localização</th>
                <th>Disponibilidade</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($materiais as $m):
                $tot = (int) $m['quantidade_total']; $dis = (int) $m['quantidade_disponivel'];
                $pct = $tot > 0 ? round($dis / $tot * 100) : 0;
                $cls = $dis === 0 ? 'zero' : ($pct <= 25 ? 'low' : ''); ?>
                <tr>
                    <td><a href="material_ver.php?id=<?= (int) $m['id'] ?>"><strong><?= e($m['nome']) ?></strong></a>
                        <small><?= e($m['codigo']) ?></small></td>
                    <td class="hide-sm"><?= e($m['categoria'] ?: '—') ?></td>
                    <td class="hide-sm"><?= e($m['localizacao'] ?: '—') ?></td>
                    <td style="min-width:150px">
                        <strong><?= $dis ?></strong> <span class="sub" style="display:inline">de <?= $tot ?></span>
                        <div class="meter <?= $cls ?>"><i style="width:<?= $pct ?>%"></i></div>
                    </td>
                    <td class="actions" style="justify-content:flex-end">
                        <?php if ($m['ativo'] && $dis > 0): ?>
                            <a class="btn btn-sm" href="emprestimo_form.php?material_id=<?= (int) $m['id'] ?>">
                                <?= can('operar_emprestimos') ? 'Emprestar' : 'Solicitar' ?></a>
                        <?php endif; ?>
                        <?php if (can('gerenciar_materiais')): ?>
                            <a class="btn btn-sm btn-outline" href="material_form.php?id=<?= (int) $m['id'] ?>">Editar</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$materiais): ?><tr><td colspan="5" class="empty">Nenhum material encontrado.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= links_paginacao($pagina, $paginas) ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
