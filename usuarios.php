<?php
require __DIR__ . '/includes/bootstrap.php';
require_can('gerenciar_usuarios');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('acao') === 'alternar') {
    $id = (int) post('id');
    if ($id === uid()) {
        flash('error', 'Você não pode desativar a própria conta.');
    } else {
        db()->prepare('UPDATE usuarios SET ativo = 1 - ativo WHERE id = ?')->execute([$id]);
        flash('success', 'Situação do usuário atualizada.');
    }
    redirect('usuarios.php');
}

$q = get('q');
$perfil = get('perfil');
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(u.nome LIKE ? OR u.email LIKE ? OR u.setor LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if (isset(PERFIS[$perfil])) {
    $where[] = 'u.perfil = ?';
    $params[] = $perfil;
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = db()->prepare(
    "SELECT u.*,
            (SELECT COUNT(*) FROM emprestimos e WHERE e.usuario_id = u.id AND e.status = 'ativo') AS ativos,
            (SELECT COUNT(*) FROM emprestimos e WHERE e.usuario_id = u.id AND e.status = 'ativo' AND e.prazo_devolucao < CURDATE()) AS atrasados
     FROM usuarios u $sqlWhere ORDER BY u.ativo DESC, u.nome"
);
$st->execute($params);
$usuarios = $st->fetchAll();

$title = 'Usuários';
$acoesTopo = '<a class="btn" href="usuario_form.php">' . icon('plus') . 'Novo usuário</a>';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
    <form class="filters" method="get">
        <div><label>Buscar</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nome, e-mail ou setor"></div>
        <div><label>Perfil</label>
            <select name="perfil"><option value="">Todos</option>
                <?php foreach (PERFIS as $k => $v): ?><option value="<?= $k ?>" <?= $perfil === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select></div>
        <div style="flex:0"><button class="btn btn-light"><?= icon('search') ?>Filtrar</button></div>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Nome</th><th class="hide-sm">Setor</th><th>Perfil</th><th class="num">Empréstimos ativos</th><th>Situação</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($usuarios as $u): ?>
                <tr>
                    <td><strong><?= e($u['nome']) ?></strong><small><?= e($u['email']) ?></small></td>
                    <td class="hide-sm"><?= e($u['setor'] ?: '—') ?></td>
                    <td><?= e(PERFIS[$u['perfil']]) ?></td>
                    <td class="num"><?= (int) $u['ativos'] ?>
                        <?php if ($u['atrasados'] > 0): ?> <?= badge($u['atrasados'] . ' atrasado(s)', 'danger') ?><?php endif; ?></td>
                    <td><?= $u['ativo'] ? badge('Ativo', 'ok') : badge('Inativo', 'muted') ?></td>
                    <td class="actions">
                        <a class="btn btn-sm btn-outline" href="usuario_form.php?id=<?= (int) $u['id'] ?>">Editar</a>
                        <?php if ((int) $u['id'] !== uid()): ?>
                        <form class="inline" method="post" data-confirm="Confirmar alteração da situação deste usuário?">
                            <?= csrf_field() ?><input type="hidden" name="acao" value="alternar"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                            <button class="btn btn-sm btn-light"><?= $u['ativo'] ? 'Desativar' : 'Reativar' ?></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$usuarios): ?><tr><td colspan="6" class="empty">Nenhum usuário encontrado.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
