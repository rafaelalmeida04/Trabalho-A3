<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$operador = can('operar_emprestimos');

$id = (int) ($_GET['id'] ?? 0);

function carregar_emprestimo(int $id): ?array
{
    $st = db()->prepare(
        "SELECT e.*, m.nome AS material, m.codigo, m.quantidade_disponivel, m.localizacao,
                u.nome AS usuario, u.email AS usuario_email, u.setor, r.nome AS registrador
         FROM emprestimos e
         JOIN materiais m ON m.id = e.material_id
         JOIN usuarios u ON u.id = e.usuario_id
         LEFT JOIN usuarios r ON r.id = e.registrado_por
         WHERE e.id = ?"
    );
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

$e = carregar_emprestimo($id);
if (!$e || (!can('ver_todos') && (int) $e['usuario_id'] !== (int) $u['id'])) {
    flash('error', 'Empréstimo não encontrado.');
    redirect('emprestimos.php');
}
$dono = (int) $e['usuario_id'] === (int) $u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = post('acao');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // trava a linha para evitar ações concorrentes
        $st = $pdo->prepare('SELECT status, quantidade, material_id FROM emprestimos WHERE id = ?' . sql_lock());
        $st->execute([$id]);
        $atual = $st->fetch();
        $mid = (int) $atual['material_id'];
        $qtd = (int) $atual['quantidade'];

        switch ($acao) {
            case 'aprovar':
                if (!$operador || $atual['status'] !== 'solicitado') throw new RuntimeException('Ação não permitida.');
                $prazo = post('prazo');
                if (!data_valida($prazo) || $prazo < date('Y-m-d')) throw new RuntimeException('Prazo de devolução inválido.');
                $up = $pdo->prepare('UPDATE materiais SET quantidade_disponivel = quantidade_disponivel - ? WHERE id = ? AND quantidade_disponivel >= ? AND ativo = 1');
                $up->execute([$qtd, $mid, $qtd]);
                if ($up->rowCount() !== 1) throw new RuntimeException('Não há unidades disponíveis suficientes para aprovar.');
                $pdo->prepare("UPDATE emprestimos SET status = 'ativo', data_retirada = NOW(), registrado_por = ?, prazo_devolucao = ? WHERE id = ?")
                    ->execute([$u['id'], $prazo, $id]);
                registrar_mov('retirada', $mid, $id, -$qtd, "Solicitação aprovada: retirada de $qtd unidade(s) por " . $e['usuario']);
                $msg = 'Solicitação aprovada e retirada registrada.';
                break;

            case 'recusar':
                if (!$operador || $atual['status'] !== 'solicitado') throw new RuntimeException('Ação não permitida.');
                $motivo = post('motivo');
                $pdo->prepare("UPDATE emprestimos SET status = 'recusado', registrado_por = ?, obs_devolucao = ? WHERE id = ?")
                    ->execute([$u['id'], $motivo ?: null, $id]);
                registrar_mov('recusa', $mid, $id, 0, 'Solicitação recusada' . ($motivo ? ": $motivo" : ''));
                $msg = 'Solicitação recusada.';
                break;

            case 'cancelar':
                if (!($dono || $operador) || $atual['status'] !== 'solicitado') throw new RuntimeException('Ação não permitida.');
                $pdo->prepare("UPDATE emprestimos SET status = 'cancelado' WHERE id = ?")->execute([$id]);
                registrar_mov('cancelamento', $mid, $id, 0, 'Solicitação cancelada');
                $msg = 'Solicitação cancelada.';
                break;

            case 'devolver':
                if (!$operador || $atual['status'] !== 'ativo') throw new RuntimeException('Ação não permitida.');
                $extraviada = (int) post('qtd_extraviada', '0');
                if ($extraviada < 0 || $extraviada > $qtd) throw new RuntimeException('Quantidade extraviada inválida.');
                $obs = post('obs_devolucao');
                $devolvida = $qtd - $extraviada;
                $pdo->prepare("UPDATE emprestimos SET status = 'devolvido', data_devolucao = NOW(), qtd_extraviada = ?, obs_devolucao = ? WHERE id = ?")
                    ->execute([$extraviada, $obs ?: null, $id]);
                $pdo->prepare('UPDATE materiais SET quantidade_disponivel = quantidade_disponivel + ?, quantidade_total = quantidade_total - ? WHERE id = ?')
                    ->execute([$devolvida, $extraviada, $mid]);
                if ($devolvida > 0) {
                    registrar_mov('devolucao', $mid, $id, $devolvida, "Devolução de $devolvida unidade(s) por " . $e['usuario']);
                }
                if ($extraviada > 0) {
                    registrar_mov('extravio', $mid, $id, -$extraviada, "$extraviada unidade(s) extraviada(s)/danificada(s)" . ($obs ? ": $obs" : ''));
                }
                $msg = $extraviada > 0 ? "Devolução registrada com $extraviada unidade(s) extraviada(s)." : 'Devolução registrada. Material de volta ao estoque.';
                break;

            case 'prorrogar':
                if (!$operador || $atual['status'] !== 'ativo') throw new RuntimeException('Ação não permitida.');
                $prazo = post('novo_prazo');
                if (!data_valida($prazo) || $prazo < date('Y-m-d')) throw new RuntimeException('Novo prazo inválido.');
                $pdo->prepare('UPDATE emprestimos SET prazo_devolucao = ? WHERE id = ?')->execute([$prazo, $id]);
                registrar_mov('prorrogacao', $mid, $id, 0, 'Prazo alterado de ' . fmt_d($e['prazo_devolucao']) . ' para ' . fmt_d($prazo));
                $msg = 'Prazo atualizado para ' . fmt_d($prazo) . '.';
                break;

            default:
                throw new RuntimeException('Ação desconhecida.');
        }
        $pdo->commit();
        flash('success', $msg);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'Erro: ' . $ex->getMessage());
    }
    redirect('emprestimo_ver.php?id=' . $id);
}

[$lbl, $cls] = status_emprestimo($e);
$atrasado = $e['status'] === 'ativo' && $e['prazo_devolucao'] < date('Y-m-d');

$st = db()->prepare('SELECT mv.*, u.nome AS usuario FROM movimentacoes mv LEFT JOIN usuarios u ON u.id = mv.usuario_id WHERE mv.emprestimo_id = ? ORDER BY mv.criado_em, mv.id');
$st->execute([$id]);
$linhaTempo = $st->fetchAll();

$title = 'Empréstimo #' . $id;
require __DIR__ . '/includes/header.php';
?>
<?php if ($atrasado): ?>
    <div class="alert alert-error">Este empréstimo está atrasado há <?= dias_atraso($e['prazo_devolucao']) ?> dia(s). Prazo era <?= fmt_d($e['prazo_devolucao']) ?>.</div>
<?php endif; ?>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h2><?= e($e['material']) ?></h2><?= badge($lbl, $cls) ?></div>
        <dl class="details">
            <dt>Código</dt><dd><a href="material_ver.php?id=<?= (int) $e['material_id'] ?>"><?= e($e['codigo']) ?></a></dd>
            <dt>Quantidade</dt><dd><?= (int) $e['quantidade'] ?> unidade(s)</dd>
            <dt>Responsável</dt><dd><?= e($e['usuario']) ?><span class="sub"><?= e($e['usuario_email']) ?><?= $e['setor'] ? ' · ' . e($e['setor']) : '' ?></span></dd>
            <dt>Solicitado em</dt><dd><?= fmt_dt($e['data_solicitacao']) ?></dd>
            <dt>Retirada</dt><dd><?= fmt_dt($e['data_retirada']) ?></dd>
            <dt>Prazo de devolução</dt><dd><?= fmt_d($e['prazo_devolucao']) ?></dd>
            <dt>Devolução</dt><dd><?= fmt_dt($e['data_devolucao']) ?></dd>
            <?php if ((int) $e['qtd_extraviada'] > 0): ?><dt>Extraviadas</dt><dd style="color:var(--danger)"><?= (int) $e['qtd_extraviada'] ?> unidade(s)</dd><?php endif; ?>
            <dt>Registrado por</dt><dd><?= e($e['registrador'] ?: '—') ?></dd>
            <dt>Observação</dt><dd><?= nl2br(e($e['observacao'] ?: '—')) ?></dd>
            <?php if ($e['obs_devolucao']): ?><dt><?= $e['status'] === 'recusado' ? 'Motivo da recusa' : 'Obs. da devolução' ?></dt><dd><?= nl2br(e($e['obs_devolucao'])) ?></dd><?php endif; ?>
        </dl>
    </div>

    <div>
        <?php if ($e['status'] === 'solicitado' && $operador): ?>
            <div class="card">
                <h2>Analisar solicitação</h2>
                <p class="sub">Disponível agora: <strong><?= (int) $e['quantidade_disponivel'] ?></strong> unidade(s)<?= $e['localizacao'] ? ' · ' . e($e['localizacao']) : '' ?></p>
                <form method="post">
                    <?= csrf_field() ?><input type="hidden" name="acao" value="aprovar">
                    <label for="prazo">Prazo de devolução</label>
                    <input type="date" id="prazo" name="prazo" min="<?= date('Y-m-d') ?>" value="<?= e(max($e['prazo_devolucao'], date('Y-m-d'))) ?>" required>
                    <div class="form-actions"><button class="btn btn-ok" <?= (int) $e['quantidade_disponivel'] < (int) $e['quantidade'] ? 'disabled title="Sem estoque suficiente"' : '' ?>><?= icon('check') ?>Aprovar e registrar retirada</button></div>
                </form>
                <form method="post" style="margin-top:18px;border-top:1px solid var(--border);padding-top:16px" data-confirm="Recusar esta solicitação?">
                    <?= csrf_field() ?><input type="hidden" name="acao" value="recusar">
                    <label for="motivo">Motivo da recusa (opcional)</label>
                    <input type="text" id="motivo" name="motivo" maxlength="250">
                    <div class="form-actions"><button class="btn btn-danger">Recusar</button></div>
                </form>
            </div>
        <?php elseif ($e['status'] === 'solicitado' && $dono): ?>
            <div class="card">
                <h2>Aguardando análise</h2>
                <p class="sub">Sua solicitação está na fila do responsável pelo estoque.</p>
                <form method="post" data-confirm="Cancelar esta solicitação?">
                    <?= csrf_field() ?><input type="hidden" name="acao" value="cancelar">
                    <button class="btn btn-outline">Cancelar solicitação</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($e['status'] === 'ativo' && $operador): ?>
            <div class="card">
                <h2>Registrar devolução</h2>
                <form method="post" data-confirm="Confirmar a devolução deste material?">
                    <?= csrf_field() ?><input type="hidden" name="acao" value="devolver">
                    <div class="form-grid">
                        <div><label for="qtd_extraviada">Unidades extraviadas/danificadas</label>
                            <input type="number" id="qtd_extraviada" name="qtd_extraviada" min="0" max="<?= (int) $e['quantidade'] ?>" value="0">
                            <span class="hint">Serão baixadas do estoque total.</span></div>
                        <div class="full"><label for="obs_devolucao">Observações</label>
                            <textarea id="obs_devolucao" name="obs_devolucao" placeholder="Estado do material, ocorrências…"></textarea></div>
                    </div>
                    <div class="form-actions"><button class="btn btn-ok"><?= icon('check') ?>Confirmar devolução</button></div>
                </form>
            </div>
            <div class="card">
                <h2>Prorrogar prazo</h2>
                <form method="post" class="filters" style="margin:0">
                    <?= csrf_field() ?><input type="hidden" name="acao" value="prorrogar">
                    <div><label for="novo_prazo">Novo prazo</label>
                        <input type="date" id="novo_prazo" name="novo_prazo" min="<?= date('Y-m-d') ?>" value="<?= e(max($e['prazo_devolucao'], date('Y-m-d'))) ?>" required></div>
                    <div style="flex:0"><button class="btn btn-light"><?= icon('clock') ?>Atualizar</button></div>
                </form>
            </div>
        <?php elseif ($e['status'] === 'ativo' && $dono): ?>
            <div class="card">
                <h2>Material com você</h2>
                <p class="sub">Devolva até <strong><?= fmt_d($e['prazo_devolucao']) ?></strong> no estoque<?= $e['localizacao'] ? ' (' . e($e['localizacao']) . ')' : '' ?>. A devolução é registrada pelo responsável pelo estoque.</p>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2>Linha do tempo</h2>
            <ul class="feed">
                <?php foreach ($linhaTempo as $mv): ?>
                    <li><span class="dot <?= e($mv['tipo']) ?>"></span>
                        <div><strong><?= e(TIPOS_MOV[$mv['tipo']] ?? $mv['tipo']) ?></strong> · <?= e($mv['descricao']) ?><br>
                            <small><?= fmt_dt($mv['criado_em']) ?><?= $mv['usuario'] ? ' · ' . e($mv['usuario']) : '' ?></small></div></li>
                <?php endforeach; ?>
                <?php if (!$linhaTempo): ?><li class="sub">Sem eventos registrados.</li><?php endif; ?>
            </ul>
        </div>
    </div>
</div>
<p><a href="emprestimos.php">← Voltar para empréstimos</a></p>
<?php require __DIR__ . '/includes/footer.php'; ?>
