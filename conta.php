<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

$erros = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $atual = $_POST['atual'] ?? '';
    $nova = $_POST['nova'] ?? '';
    $conf = $_POST['confirmacao'] ?? '';

    $st = db()->prepare('SELECT senha_hash FROM usuarios WHERE id = ?');
    $st->execute([$u['id']]);
    if (!password_verify($atual, (string) $st->fetchColumn())) $erros[] = 'A senha atual está incorreta.';
    if (strlen($nova) < 6) $erros[] = 'A nova senha deve ter pelo menos 6 caracteres.';
    if ($nova !== $conf) $erros[] = 'A confirmação não confere com a nova senha.';

    if (!$erros) {
        db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($nova, PASSWORD_DEFAULT), $u['id']]);
        flash('success', 'Senha alterada com sucesso.');
        redirect('conta.php');
    }
}

$title = 'Minha conta';
require __DIR__ . '/includes/header.php';
?>
<div class="grid grid-2">
    <div class="card">
        <h2>Meus dados</h2>
        <dl class="details">
            <dt>Nome</dt><dd><?= e($u['nome']) ?></dd>
            <dt>E-mail</dt><dd><?= e($u['email']) ?></dd>
            <dt>Perfil</dt><dd><?= e(PERFIS[$u['perfil']]) ?></dd>
            <dt>Setor</dt><dd><?= e($u['setor'] ?: '—') ?></dd>
        </dl>
    </div>
    <div class="card">
        <h2>Alterar senha</h2>
        <?php foreach ($erros as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div style="margin-bottom:12px"><label for="atual">Senha atual</label><input type="password" id="atual" name="atual" required autocomplete="current-password"></div>
            <div style="margin-bottom:12px"><label for="nova">Nova senha</label><input type="password" id="nova" name="nova" required minlength="6" autocomplete="new-password"></div>
            <div><label for="confirmacao">Confirmar nova senha</label><input type="password" id="confirmacao" name="confirmacao" required minlength="6" autocomplete="new-password"></div>
            <div class="form-actions"><button class="btn" type="submit">Alterar senha</button></div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
