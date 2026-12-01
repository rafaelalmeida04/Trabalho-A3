<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$operador = can('operar_emprestimos');

$materiais = db()->query('SELECT id, codigo, nome, quantidade_disponivel FROM materiais WHERE ativo = 1 ORDER BY nome')->fetchAll();
$usuarios = $operador
    ? db()->query('SELECT id, nome, setor FROM usuarios WHERE ativo = 1 ORDER BY nome')->fetchAll()
    : [];

$dados = [
    'material_id' => (int) ($_GET['material_id'] ?? 0),
    'usuario_id'  => (int) $u['id'],
    'quantidade'  => 1,
    'prazo'       => date('Y-m-d', strtotime('+' . (int) config('prazo_padrao_dias', 7) . ' days')),
    'observacao'  => '',
];

$erros = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dados['material_id'] = (int) post('material_id');
    $dados['usuario_id'] = $operador ? (int) post('usuario_id') : (int) $u['id'];
    $dados['quantidade'] = (int) post('quantidade');
    $dados['prazo'] = post('prazo');
    $dados['observacao'] = post('observacao');

    $st = db()->prepare('SELECT * FROM materiais WHERE id = ? AND ativo = 1');
    $st->execute([$dados['material_id']]);
    $mat = $st->fetch();

    if (!$mat) $erros[] = 'Selecione um material válido.';
    if ($dados['quantidade'] < 1) $erros[] = 'A quantidade deve ser pelo menos 1.';
    if ($mat && $dados['quantidade'] > (int) $mat['quantidade_disponivel']) {
        $erros[] = 'Quantidade indisponível: há apenas ' . (int) $mat['quantidade_disponivel'] . ' unidade(s) de "' . $mat['nome'] . '".';
    }
    if (!data_valida($dados['prazo']) || $dados['prazo'] < date('Y-m-d')) $erros[] = 'Informe um prazo de devolução a partir de hoje.';

    $st = db()->prepare('SELECT nome FROM usuarios WHERE id = ? AND ativo = 1');
    $st->execute([$dados['usuario_id']]);
    $nomeUsuario = $st->fetchColumn();
    if (!$nomeUsuario) $erros[] = 'Selecione quem está retirando o material.';

    if (!$erros) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($operador) {
                // Retirada imediata: baixa o estoque de forma atômica
                $up = $pdo->prepare('UPDATE materiais SET quantidade_disponivel = quantidade_disponivel - ? WHERE id = ? AND quantidade_disponivel >= ?');
                $up->execute([$dados['quantidade'], $mat['id'], $dados['quantidade']]);
                if ($up->rowCount() !== 1) {
                    throw new RuntimeException('O estoque mudou e não há mais unidades suficientes.');
                }
                $pdo->prepare("INSERT INTO emprestimos (material_id, usuario_id, registrado_por, quantidade, status, data_retirada, prazo_devolucao, observacao)
                               VALUES (?, ?, ?, ?, 'ativo', NOW(), ?, ?)")
                    ->execute([$mat['id'], $dados['usuario_id'], $u['id'], $dados['quantidade'], $dados['prazo'], $dados['observacao'] ?: null]);
                $eid = (int) $pdo->lastInsertId();
                registrar_mov('retirada', (int) $mat['id'], $eid, -$dados['quantidade'],
                    'Retirada de ' . $dados['quantidade'] . ' unidade(s) por ' . $nomeUsuario);
                $msg = 'Empréstimo registrado. Devolução até ' . fmt_d($dados['prazo']) . '.';
            } else {
                $pdo->prepare("INSERT INTO emprestimos (material_id, usuario_id, quantidade, status, via_solicitacao, prazo_devolucao, observacao)
                               VALUES (?, ?, ?, 'solicitado', 1, ?, ?)")
                    ->execute([$mat['id'], $dados['usuario_id'], $dados['quantidade'], $dados['prazo'], $dados['observacao'] ?: null]);
                $eid = (int) $pdo->lastInsertId();
                registrar_mov('solicitacao', (int) $mat['id'], $eid, 0, 'Solicitação de ' . $dados['quantidade'] . ' unidade(s) por ' . $nomeUsuario);
                $msg = 'Solicitação enviada! O responsável pelo estoque vai analisar seu pedido.';
            }
            $pdo->commit();
            flash('success', $msg);
            redirect('emprestimo_ver.php?id=' . $eid);
        } catch (Throwable $ex) {
            $pdo->rollBack();
            $erros[] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Erro ao registrar: ' . $ex->getMessage();
        }
    }
}

$title = $operador ? 'Novo empréstimo' : 'Solicitar material';
require __DIR__ . '/includes/header.php';
?>
<div class="card" style="max-width:760px">
    <?php if (!$operador): ?>
        <div class="alert alert-info">Sua solicitação será analisada pelo responsável pelo estoque. Você acompanha o status em “Meus empréstimos”.</div>
    <?php endif; ?>
    <?php foreach ($erros as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="full"><label for="material_id">Material</label>
                <select id="material_id" name="material_id" required>
                    <option value="">Selecione…</option>
                    <?php foreach ($materiais as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" data-disp="<?= (int) $m['quantidade_disponivel'] ?>"
                            <?= $dados['material_id'] === (int) $m['id'] ? 'selected' : '' ?> <?= (int) $m['quantidade_disponivel'] === 0 ? 'disabled' : '' ?>>
                            <?= e($m['nome']) ?> (<?= e($m['codigo']) ?>) — <?= (int) $m['quantidade_disponivel'] ?> disp.
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="hint" id="dispInfo"></span>
            </div>
            <?php if ($operador): ?>
            <div class="full"><label for="usuario_id">Quem está retirando</label>
                <select id="usuario_id" name="usuario_id" required>
                    <?php foreach ($usuarios as $us): ?>
                        <option value="<?= (int) $us['id'] ?>" <?= $dados['usuario_id'] === (int) $us['id'] ? 'selected' : '' ?>>
                            <?= e($us['nome']) ?><?= $us['setor'] ? ' — ' . e($us['setor']) : '' ?></option>
                    <?php endforeach; ?>
                </select></div>
            <?php endif; ?>
            <div><label for="quantidade">Quantidade</label>
                <input type="number" id="quantidade" name="quantidade" min="1" required value="<?= (int) $dados['quantidade'] ?>"></div>
            <div><label for="prazo">Devolver até</label>
                <input type="date" id="prazo" name="prazo" min="<?= date('Y-m-d') ?>" required value="<?= e($dados['prazo']) ?>"></div>
            <div class="full"><label for="observacao">Observação</label>
                <textarea id="observacao" name="observacao" placeholder="Finalidade, local de uso, etc."><?= e($dados['observacao']) ?></textarea></div>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit"><?= icon('check') ?><?= $operador ? 'Registrar retirada' : 'Enviar solicitação' ?></button>
            <a class="btn btn-outline" href="emprestimos.php">Cancelar</a>
        </div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
