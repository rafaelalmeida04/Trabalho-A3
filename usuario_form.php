<?php
require __DIR__ . '/includes/bootstrap.php';
require_can('gerenciar_usuarios');

$id = (int) ($_GET['id'] ?? 0);
$usuario = ['nome' => '', 'email' => '', 'perfil' => 'funcionario', 'setor' => '', 'ativo' => 1];
if ($id) {
    $st = db()->prepare('SELECT * FROM usuarios WHERE id = ?');
    $st->execute([$id]);
    $usuario = $st->fetch();
    if (!$usuario) {
        flash('error', 'Usuário não encontrado.');
        redirect('usuarios.php');
    }
}

$erros = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario['nome'] = post('nome');
    $usuario['email'] = mb_strtolower(post('email'));
    $usuario['perfil'] = post('perfil');
    $usuario['setor'] = post('setor');
    $senha = $_POST['senha'] ?? '';

    if ($usuario['nome'] === '') $erros[] = 'Informe o nome.';
    if (!filter_var($usuario['email'], FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail inválido.';
    if (!isset(PERFIS[$usuario['perfil']])) $erros[] = 'Perfil inválido.';
    if (!$id && strlen($senha) < 6) $erros[] = 'A senha deve ter pelo menos 6 caracteres.';
    if ($id && $senha !== '' && strlen($senha) < 6) $erros[] = 'A nova senha deve ter pelo menos 6 caracteres.';
    if ($id === uid() && $usuario['perfil'] !== 'admin') $erros[] = 'Você não pode remover seu próprio perfil de administrador.';

    $st = db()->prepare('SELECT id FROM usuarios WHERE email = ? AND id <> ?');
    $st->execute([$usuario['email'], $id]);
    if ($st->fetch()) $erros[] = 'Já existe um usuário com esse e-mail.';

    if (!$erros) {
        if ($id) {
            db()->prepare('UPDATE usuarios SET nome = ?, email = ?, perfil = ?, setor = ? WHERE id = ?')
                ->execute([$usuario['nome'], $usuario['email'], $usuario['perfil'], $usuario['setor'] ?: null, $id]);
            if ($senha !== '') {
                db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
                    ->execute([password_hash($senha, PASSWORD_DEFAULT), $id]);
            }
            flash('success', 'Usuário atualizado.');
        } else {
            db()->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, setor) VALUES (?, ?, ?, ?, ?)')
                ->execute([$usuario['nome'], $usuario['email'], password_hash($senha, PASSWORD_DEFAULT), $usuario['perfil'], $usuario['setor'] ?: null]);
            flash('success', 'Usuário criado.');
        }
        redirect('usuarios.php');
    }
}

$title = $id ? 'Editar usuário' : 'Novo usuário';
require __DIR__ . '/includes/header.php';
?>
<div class="card" style="max-width:760px">
    <?php foreach ($erros as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div><label for="nome">Nome</label><input type="text" id="nome" name="nome" required value="<?= e($usuario['nome']) ?>"></div>
            <div><label for="email">E-mail</label><input type="email" id="email" name="email" required value="<?= e($usuario['email']) ?>"></div>
            <div><label for="perfil">Perfil</label>
                <select id="perfil" name="perfil">
                    <?php foreach (PERFIS as $k => $v): ?><option value="<?= $k ?>" <?= $usuario['perfil'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
                </select>
                <span class="hint">Funcionário: solicita e acompanha · Estoque: opera empréstimos · Gestor: acompanha relatórios · Admin: tudo.</span>
            </div>
            <div><label for="setor">Setor</label><input type="text" id="setor" name="setor" value="<?= e($usuario['setor']) ?>"></div>
            <div class="full"><label for="senha"><?= $id ? 'Nova senha (deixe em branco para manter)' : 'Senha' ?></label>
                <input type="password" id="senha" name="senha" <?= $id ? '' : 'required' ?> minlength="6" autocomplete="new-password"></div>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit"><?= icon('check') ?>Salvar</button>
            <a class="btn btn-outline" href="usuarios.php">Cancelar</a>
        </div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
