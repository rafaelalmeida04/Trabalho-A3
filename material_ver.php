<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM materiais WHERE id = ?');
$st->execute([$id]);
$m = $st->fetch();
if (!$m || (!$m['ativo'] && !can('gerenciar_materiais'))) {
    flash('error', 'Material não encontrado.');
    redirect('materiais.php');
}

$emprestimosAtivos = [];
$movs = [];
if (can('ver_todos')) {
    $st = db()->prepare(
        "SELECT e.*, u.nome AS usuario FROM emprestimos e JOIN usuarios u ON u.id = e.usuario_id
         WHERE e.material_id = ? AND e.status IN ('ativo','solicitado') ORDER BY e.prazo_devolucao"
    );
    $st->execute([$id]);
    $emprestimosAtivos = $st->fetchAll();

    $st = db()->prepare(
        'SELECT mv.*, u.nome AS usuario FROM movimentacoes mv LEFT JOIN usuarios u ON u.id = mv.usuario_id
         WHERE mv.material_id = ? ORDER BY mv.criado_em DESC, mv.id DESC LIMIT 30'
    );
    $st->execute([$id]);
    $movs = $st->fetchAll();
}

$tot = (int) $m['quantidade_total'];
$dis = (int) $m['quantidade_disponivel'];

$title = $m['nome'];
$acoesTopo = '';
if ($m['ativo'] && $dis > 0) {
    $acoesTopo .= '<a class="btn" href="emprestimo_form.php?material_id=' . $id . '">' . icon('swap') . (can('operar_emprestimos') ? 'Emprestar' : 'Solicitar') . '</a>';
}
if (can('gerenciar_materiais')) {
    $acoesTopo .= '<a class="btn btn-outline" href="material_form.php?id=' . $id . '">Editar</a>';
}
require __DIR__ . '/includes/header.php';
?>
<div class="stats">
    <div class="stat <?= $dis === 0 ? 'danger' : 'ok' ?>"><span>Disponível agora</span><strong><?= $dis ?></strong><small>de <?= $tot ?> no estoque</small></div>
    <div class="stat"><span>Emprestado</span><strong><?= $tot - $dis ?></strong><small>unidade(s) fora do estoque</small></div>
    <div class="stat"><span>Código</span><strong style="font-size:1.3rem"><?= e($m['codigo']) ?></strong><small><?= $m['ativo'] ? 'Ativo' : 'Inativo' ?></small></div>
</div>

<div class="grid <?= can('ver_todos') ? 'grid-2' : '' ?>">
    <div class="card">
        <h2>Detalhes</h2>
        <dl class="details">
            <dt>Nome</dt><dd><?= e($m['nome']) ?></dd>
            <dt>Categoria</dt><dd><?= e($m['categoria'] ?: '—') ?></dd>
            <dt>Localização</dt><dd><?= e($m['localizacao'] ?: '—') ?></dd>
            <dt>Descrição</dt><dd><?= nl2br(e($m['descricao'] ?: '—')) ?></dd>
            <dt>Cadastrado em</dt><dd><?= fmt_dt($m['criado_em']) ?></dd>
            <dt>Última alteração</dt><dd><?= fmt_dt($m['atualizado_em']) ?></dd>
        </dl>
    </div>
    <?php if (can('ver_todos')): ?>
    <div class="card">
        <h2>Com quem está</h2>
        <?php if (!$emprestimosAtivos): ?><p class="sub">Nenhuma unidade emprestada ou solicitada.</p><?php endif; ?>
        <ul class="feed">
            <?php foreach ($emprestimosAtivos as $e): [$lbl, $cls] = status_emprestimo($e); ?>
                <li><div style="flex:1"><a href="emprestimo_ver.php?id=<?= (int) $e['id'] ?>"><strong><?= e($e['usuario']) ?></strong></a>
                    · <?= (int) $e['quantidade'] ?> un.<br><small>Devolver até <?= fmt_d($e['prazo_devolucao']) ?></small></div>
                    <div><?= badge($lbl, $cls) ?></div></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
</div>

<?php if (can('ver_todos')): ?>
<div class="card">
    <div class="card-head"><h2>Histórico do material</h2>
        <a class="btn btn-sm btn-outline" href="movimentacoes.php?material_id=<?= $id ?>">Ver tudo</a></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Data</th><th>Tipo</th><th>Descrição</th><th class="num">Qtd.</th><th class="hide-sm">Por</th></tr></thead>
            <tbody>
            <?php foreach ($movs as $mv): ?>
                <tr>
                    <td class="nowrap"><?= fmt_dt($mv['criado_em']) ?></td>
                    <td><?= e(TIPOS_MOV[$mv['tipo']] ?? $mv['tipo']) ?></td>
                    <td><?= $mv['emprestimo_id'] ? '<a href="emprestimo_ver.php?id=' . (int) $mv['emprestimo_id'] . '">' . e($mv['descricao']) . '</a>' : e($mv['descricao']) ?></td>
                    <td class="num"><?= $mv['quantidade'] > 0 ? '+' : '' ?><?= (int) $mv['quantidade'] ?></td>
                    <td class="hide-sm"><?= e($mv['usuario'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$movs): ?><tr><td colspan="5" class="empty">Sem movimentações.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
