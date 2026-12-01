<?php
require __DIR__ . '/includes/bootstrap.php';
require_can('gerenciar_materiais');

$id = (int) ($_GET['id'] ?? 0);
$material = ['codigo' => '', 'nome' => '', 'descricao' => '', 'categoria' => '', 'localizacao' => '',
             'quantidade_total' => 1, 'quantidade_disponivel' => 1, 'ativo' => 1];
if ($id) {
    $st = db()->prepare('SELECT * FROM materiais WHERE id = ?');
    $st->execute([$id]);
    $material = $st->fetch();
    if (!$material) {
        flash('error', 'Material não encontrado.');
        redirect('materiais.php');
    }
}
$emprestado = (int) $material['quantidade_total'] - (int) $material['quantidade_disponivel'];

$erros = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = post('acao', 'salvar');
    $pdo = db();

    if ($id && $acao === 'inativar') {
        if ($emprestado > 0) {
            flash('error', 'Não é possível inativar: há unidades emprestadas. Registre as devoluções primeiro.');
        } else {
            $pdo->prepare('UPDATE materiais SET ativo = 0 WHERE id = ?')->execute([$id]);
            $pdo->prepare("UPDATE emprestimos SET status = 'cancelado' WHERE material_id = ? AND status = 'solicitado'")->execute([$id]);
            registrar_mov('inativacao', $id, null, 0, 'Material inativado');
            flash('success', 'Material inativado.');
        }
        redirect('material_form.php?id=' . $id);
    }
    if ($id && $acao === 'reativar') {
        $pdo->prepare('UPDATE materiais SET ativo = 1 WHERE id = ?')->execute([$id]);
        registrar_mov('edicao', $id, null, 0, 'Material reativado');
        flash('success', 'Material reativado.');
        redirect('material_form.php?id=' . $id);
    }

    $novo = [
        'codigo'      => mb_strtoupper(post('codigo')),
        'nome'        => post('nome'),
        'descricao'   => post('descricao'),
        'categoria'   => post('categoria'),
        'localizacao' => post('localizacao'),
    ];
    $qtdTotal = filter_var(post('quantidade_total'), FILTER_VALIDATE_INT);
    $motivo = post('motivo');

    if ($novo['codigo'] === '') $erros[] = 'Informe o código do material.';
    if ($novo['nome'] === '') $erros[] = 'Informe o nome do material.';
    if ($qtdTotal === false || $qtdTotal < 0) $erros[] = 'Quantidade total inválida.';
    elseif ($qtdTotal < $emprestado) $erros[] = "A quantidade total não pode ser menor que as $emprestado unidade(s) emprestada(s) no momento.";

    $st = $pdo->prepare('SELECT id FROM materiais WHERE codigo = ? AND id <> ?');
    $st->execute([$novo['codigo'], $id]);
    if ($st->fetch()) $erros[] = 'Já existe um material com esse código.';

    if (!$erros) {
        $pdo->beginTransaction();
        try {
            if ($id) {
                // relê o estoque com trava para não sobrescrever retiradas/devoluções concorrentes
                $lk = $pdo->prepare('SELECT quantidade_total, quantidade_disponivel FROM materiais WHERE id = ?' . sql_lock());
                $lk->execute([$id]);
                $travado = $lk->fetch();
                $material['quantidade_total'] = $travado['quantidade_total'];
                $emprestado = (int) $travado['quantidade_total'] - (int) $travado['quantidade_disponivel'];
                if ($qtdTotal < $emprestado) {
                    throw new RuntimeException("A quantidade total não pode ser menor que as $emprestado unidade(s) emprestada(s) no momento.");
                }
                $pdo->prepare('UPDATE materiais SET codigo = ?, nome = ?, descricao = ?, categoria = ?, localizacao = ?, atualizado_em = NOW() WHERE id = ?')
                    ->execute([$novo['codigo'], $novo['nome'], $novo['descricao'] ?: null, $novo['categoria'] ?: null, $novo['localizacao'] ?: null, $id]);
                $diff = $qtdTotal - (int) $material['quantidade_total'];
                if ($diff !== 0) {
                    $pdo->prepare('UPDATE materiais SET quantidade_total = ?, quantidade_disponivel = ? - ? WHERE id = ?')
                        ->execute([$qtdTotal, $qtdTotal, $emprestado, $id]);
                    $tipo = $motivo === 'entrada' && $diff > 0 ? 'entrada' : 'ajuste';
                    $desc = $tipo === 'entrada'
                        ? "Entrada de $diff unidade(s) no estoque"
                        : 'Ajuste de inventário: ' . $material['quantidade_total'] . ' → ' . $qtdTotal . ($motivo && $motivo !== 'entrada' ? " ($motivo)" : '');
                    registrar_mov($tipo, $id, null, $diff, $desc);
                }
                registrar_mov('edicao', $id, null, 0, 'Dados do material atualizados');
                flash('success', 'Material atualizado.');
            } else {
                $pdo->prepare('INSERT INTO materiais (codigo, nome, descricao, categoria, localizacao, quantidade_total, quantidade_disponivel)
                               VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$novo['codigo'], $novo['nome'], $novo['descricao'] ?: null, $novo['categoria'] ?: null, $novo['localizacao'] ?: null, $qtdTotal, $qtdTotal]);
                $id = (int) $pdo->lastInsertId();
                registrar_mov('cadastro', $id, null, $qtdTotal, 'Cadastro de ' . $novo['nome']);
                flash('success', 'Material cadastrado.');
            }
            $pdo->commit();
            redirect('material_ver.php?id=' . $id);
        } catch (Throwable $ex) {
            $pdo->rollBack();
            $erros[] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Erro ao salvar: ' . $ex->getMessage();
        }
    }
    $material = array_merge($material, $novo, ['quantidade_total' => $qtdTotal === false ? post('quantidade_total') : $qtdTotal]);
}

$categorias = db()->query("SELECT DISTINCT categoria FROM materiais WHERE categoria IS NOT NULL AND categoria <> '' ORDER BY categoria")
    ->fetchAll(PDO::FETCH_COLUMN);

$title = $id ? 'Editar material' : 'Novo material';
require __DIR__ . '/includes/header.php';
?>
<div class="card" style="max-width:860px">
    <?php foreach ($erros as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
    <?php if ($id && !$material['ativo']): ?><div class="alert alert-warn">Este material está inativo e não aparece para empréstimo.</div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div><label for="codigo">Código</label><input type="text" id="codigo" name="codigo" required maxlength="40" value="<?= e($material['codigo']) ?>" placeholder="Ex.: FER-010"></div>
            <div><label for="nome">Nome</label><input type="text" id="nome" name="nome" required maxlength="150" value="<?= e($material['nome']) ?>"></div>
            <div><label for="categoria">Categoria</label>
                <input type="text" id="categoria" name="categoria" list="cats" maxlength="80" value="<?= e($material['categoria']) ?>">
                <datalist id="cats"><?php foreach ($categorias as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></div>
            <div><label for="localizacao">Localização</label><input type="text" id="localizacao" name="localizacao" maxlength="120" value="<?= e($material['localizacao']) ?>" placeholder="Ex.: Prateleira A1"></div>
            <div class="full"><label for="descricao">Descrição</label><textarea id="descricao" name="descricao"><?= e($material['descricao']) ?></textarea></div>
            <div><label for="quantidade_total">Quantidade total no estoque</label>
                <input type="number" id="quantidade_total" name="quantidade_total" min="<?= $emprestado ?>" required value="<?= e($material['quantidade_total']) ?>">
                <?php if ($id): ?><span class="hint"><?= $emprestado ?> unidade(s) emprestada(s) agora. Alterar a quantidade registra um movimento no histórico.</span><?php endif; ?>
            </div>
            <?php if ($id): ?>
            <div><label for="motivo">Motivo da alteração de quantidade</label>
                <select id="motivo" name="motivo">
                    <option value="entrada">Entrada de novas unidades</option>
                    <option value="conferência física">Conferência física (inventário)</option>
                    <option value="descarte/avaria">Descarte ou avaria</option>
                    <option value="correção de cadastro">Correção de cadastro</option>
                </select></div>
            <?php endif; ?>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit"><?= icon('check') ?>Salvar</button>
            <a class="btn btn-outline" href="<?= $id ? 'material_ver.php?id=' . $id : 'materiais.php' ?>">Cancelar</a>
        </div>
    </form>
    <?php if ($id): ?>
        <form method="post" style="margin-top:18px;border-top:1px solid var(--border);padding-top:16px"
              data-confirm="<?= $material['ativo'] ? 'Inativar este material? Solicitações pendentes serão canceladas.' : 'Reativar este material?' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="<?= $material['ativo'] ? 'inativar' : 'reativar' ?>">
            <button class="btn btn-sm <?= $material['ativo'] ? 'btn-danger' : 'btn-ok' ?>"><?= $material['ativo'] ? 'Inativar material' : 'Reativar material' ?></button>
        </form>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
