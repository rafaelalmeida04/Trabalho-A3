<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$pdo = db();
$title = 'Olá, ' . explode(' ', $u['nome'])[0];

if (can('ver_todos')) {
    $mat = $pdo->query('SELECT COUNT(*) AS itens, COALESCE(SUM(quantidade_total),0) AS total, COALESCE(SUM(quantidade_disponivel),0) AS disp,
                               SUM(quantidade_disponivel = 0) AS esgotados FROM materiais WHERE ativo = 1')->fetch();
    $emp = $pdo->query("SELECT SUM(status = 'ativo') AS ativos,
                               SUM(status = 'ativo' AND prazo_devolucao < CURDATE()) AS atrasados,
                               SUM(status = 'ativo' AND prazo_devolucao = CURDATE()) AS vencem_hoje,
                               SUM(status = 'solicitado') AS solicitados
                        FROM emprestimos")->fetch();
    $st = $pdo->prepare("SELECT COUNT(*) AS total, SUM(DATE(data_devolucao) <= prazo_devolucao) AS no_prazo
                         FROM emprestimos WHERE status = 'devolvido' AND data_devolucao >= ?");
    $st->execute([date('Y-m-d H:i:s', strtotime('-30 days'))]);
    $taxa = $st->fetch();
    $taxaPct = $taxa['total'] > 0 ? round($taxa['no_prazo'] / $taxa['total'] * 100) : null;

    $atrasados = $pdo->query(
        "SELECT e.id, e.quantidade, e.prazo_devolucao, m.nome AS material, u.nome AS usuario, u.setor
         FROM emprestimos e JOIN materiais m ON m.id = e.material_id JOIN usuarios u ON u.id = e.usuario_id
         WHERE e.status = 'ativo' AND e.prazo_devolucao <= CURDATE() ORDER BY e.prazo_devolucao LIMIT 8"
    )->fetchAll();
    $solicitacoes = $pdo->query(
        "SELECT e.id, e.quantidade, e.data_solicitacao, m.nome AS material, u.nome AS usuario
         FROM emprestimos e JOIN materiais m ON m.id = e.material_id JOIN usuarios u ON u.id = e.usuario_id
         WHERE e.status = 'solicitado' ORDER BY e.data_solicitacao LIMIT 6"
    )->fetchAll();
    $movs = $pdo->query(
        'SELECT mv.*, m.nome AS material, u.nome AS usuario FROM movimentacoes mv
         LEFT JOIN materiais m ON m.id = mv.material_id LEFT JOIN usuarios u ON u.id = mv.usuario_id
         ORDER BY mv.criado_em DESC, mv.id DESC LIMIT 8'
    )->fetchAll();
    $baixos = $pdo->query(
        'SELECT id, nome, codigo, quantidade_total, quantidade_disponivel FROM materiais
         WHERE ativo = 1 AND quantidade_total > 0 AND (quantidade_disponivel <= 1 OR quantidade_disponivel * 4 <= quantidade_total)
         ORDER BY quantidade_disponivel * 1.0 / quantidade_total, nome LIMIT 6'
    )->fetchAll();

    $acoesTopo = can('operar_emprestimos')
        ? '<a class="btn" href="emprestimo_form.php">' . icon('plus') . 'Novo empréstimo</a>'
        : '';
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="stats">
        <a class="stat" href="materiais.php"><span><?= icon('box') ?>Itens disponíveis</span>
            <strong><?= fmt_num($mat['disp']) ?></strong><small>de <?= fmt_num($mat['total']) ?> unidades · <?= (int) $mat['itens'] ?> materiais</small></a>
        <a class="stat" href="emprestimos.php?aba=ativos"><span><?= icon('swap') ?>Empréstimos ativos</span>
            <strong><?= (int) $emp['ativos'] ?></strong><small><?= (int) $emp['vencem_hoje'] ?> vence(m) hoje</small></a>
        <a class="stat <?= $emp['atrasados'] > 0 ? 'danger' : 'ok' ?>" href="emprestimos.php?aba=atrasados"><span><?= icon('alert') ?>Atrasados</span>
            <strong><?= (int) $emp['atrasados'] ?></strong><small>pendentes de devolução</small></a>
        <a class="stat <?= $emp['solicitados'] > 0 ? 'warn' : '' ?>" href="emprestimos.php?aba=solicitados"><span><?= icon('inbox') ?>Solicitações</span>
            <strong><?= (int) $emp['solicitados'] ?></strong><small>aguardando análise</small></a>
        <div class="stat ok"><span><?= icon('check') ?>Devolução no prazo</span>
            <strong><?= $taxaPct === null ? '—' : $taxaPct . '%' ?></strong><small>últimos 30 dias</small></div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>Atrasados e vencendo hoje</h2><a class="btn btn-sm btn-outline" href="emprestimos.php?aba=atrasados">Ver todos</a></div>
            <?php if (!$atrasados): ?><p class="sub">Nenhum empréstimo atrasado. 🎉</p><?php endif; ?>
            <ul class="feed">
                <?php foreach ($atrasados as $a): $dias = dias_atraso($a['prazo_devolucao']); ?>
                    <li><div style="flex:1"><a href="emprestimo_ver.php?id=<?= (int) $a['id'] ?>"><strong><?= e($a['material']) ?></strong></a> · <?= (int) $a['quantidade'] ?> un.<br>
                        <small><?= e($a['usuario']) ?><?= $a['setor'] ? ' · ' . e($a['setor']) : '' ?> · prazo <?= fmt_d($a['prazo_devolucao']) ?></small></div>
                        <div><?= $dias > 0 ? badge($dias . ' dia(s)', 'danger') : badge('Hoje', 'warn') ?></div></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="card">
            <div class="card-head"><h2>Solicitações pendentes</h2><a class="btn btn-sm btn-outline" href="emprestimos.php?aba=solicitados">Ver todas</a></div>
            <?php if (!$solicitacoes): ?><p class="sub">Nenhuma solicitação aguardando.</p><?php endif; ?>
            <ul class="feed">
                <?php foreach ($solicitacoes as $s): ?>
                    <li><span class="dot solicitacao"></span><div style="flex:1"><a href="emprestimo_ver.php?id=<?= (int) $s['id'] ?>"><strong><?= e($s['material']) ?></strong></a> · <?= (int) $s['quantidade'] ?> un.<br>
                        <small><?= e($s['usuario']) ?> · <?= fmt_dt($s['data_solicitacao']) ?></small></div></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="card">
            <div class="card-head"><h2>Estoque baixo</h2><a class="btn btn-sm btn-outline" href="materiais.php">Materiais</a></div>
            <?php if (!$baixos): ?><p class="sub">Todos os materiais com boa disponibilidade.</p><?php endif; ?>
            <div class="bars">
                <?php foreach ($baixos as $b): $pct = round($b['quantidade_disponivel'] / $b['quantidade_total'] * 100); ?>
                    <div class="bar-row"><a class="label" href="material_ver.php?id=<?= (int) $b['id'] ?>"><?= e($b['nome']) ?></a>
                        <div class="track <?= $b['quantidade_disponivel'] == 0 ? 'danger' : '' ?>"><i style="width:<?= max(3, $pct) ?>%"></i></div>
                        <b><?= (int) $b['quantidade_disponivel'] ?>/<?= (int) $b['quantidade_total'] ?></b></div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h2>Últimas movimentações</h2><a class="btn btn-sm btn-outline" href="movimentacoes.php">Histórico</a></div>
            <ul class="feed">
                <?php foreach ($movs as $mv): ?>
                    <li><span class="dot <?= e($mv['tipo']) ?>"></span>
                        <div><strong><?= e(TIPOS_MOV[$mv['tipo']] ?? $mv['tipo']) ?></strong> · <?= e($mv['material'] ?? '') ?><br>
                            <small><?= e($mv['descricao']) ?> · <?= fmt_dt($mv['criado_em']) ?></small></div></li>
                <?php endforeach; ?>
                <?php if (!$movs): ?><li class="sub">Sem movimentações ainda.</li><?php endif; ?>
            </ul>
        </div>
    </div>
    <?php
} else {
    // Visão do funcionário
    $st = $pdo->prepare(
        "SELECT e.*, m.nome AS material, m.codigo FROM emprestimos e JOIN materiais m ON m.id = e.material_id
         WHERE e.usuario_id = ? AND e.status IN ('ativo','solicitado') ORDER BY e.status = 'ativo' DESC, e.prazo_devolucao"
    );
    $st->execute([$u['id']]);
    $meus = $st->fetchAll();
    $ativos = count(array_filter($meus, fn($x) => $x['status'] === 'ativo'));
    $atrasados = count(array_filter($meus, fn($x) => $x['status'] === 'ativo' && $x['prazo_devolucao'] < date('Y-m-d')));
    $pend = count(array_filter($meus, fn($x) => $x['status'] === 'solicitado'));
    $disp = (int) $pdo->query('SELECT COUNT(*) FROM materiais WHERE ativo = 1 AND quantidade_disponivel > 0')->fetchColumn();

    $acoesTopo = '<a class="btn" href="emprestimo_form.php">' . icon('plus') . 'Solicitar material</a>';
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="stats">
        <div class="stat"><span><?= icon('swap') ?>Comigo agora</span><strong><?= $ativos ?></strong><small>empréstimo(s) ativo(s)</small></div>
        <div class="stat <?= $atrasados ? 'danger' : 'ok' ?>"><span><?= icon('alert') ?>Atrasados</span><strong><?= $atrasados ?></strong><small>devolva o quanto antes</small></div>
        <div class="stat <?= $pend ? 'warn' : '' ?>"><span><?= icon('inbox') ?>Solicitações</span><strong><?= $pend ?></strong><small>aguardando o estoque</small></div>
        <a class="stat" href="materiais.php?disp=sim"><span><?= icon('box') ?>Materiais disponíveis</span><strong><?= $disp ?></strong><small>consulte o catálogo</small></a>
    </div>
    <div class="card">
        <div class="card-head"><h2>Meus empréstimos em aberto</h2><a class="btn btn-sm btn-outline" href="emprestimos.php?aba=todos">Histórico completo</a></div>
        <?php if (!$meus): ?>
            <div class="empty"><p>Você não tem empréstimos em aberto.</p><a class="btn" href="materiais.php">Ver materiais disponíveis</a></div>
        <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Material</th><th class="num">Qtd.</th><th>Prazo</th><th>Situação</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($meus as $m): [$lbl, $cls] = status_emprestimo($m); ?>
                <tr><td><strong><?= e($m['material']) ?></strong><small><?= e($m['codigo']) ?></small></td>
                    <td class="num"><?= (int) $m['quantidade'] ?></td>
                    <td><?= fmt_d($m['prazo_devolucao']) ?></td>
                    <td><?= badge($lbl, $cls) ?></td>
                    <td><a class="btn btn-sm btn-outline" href="emprestimo_ver.php?id=<?= (int) $m['id'] ?>">Abrir</a></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
    <?php
}
require __DIR__ . '/includes/footer.php';
