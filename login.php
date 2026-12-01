<?php
require __DIR__ . '/includes/bootstrap.php';

$erro = '';
$semBanco = false;

try {
    if (!db_instalado()) {
        redirect('install.php');
    }
    if (current_user()) {
        redirect('index.php');
    }
} catch (Throwable $e) {
    $semBanco = true;
}

if (!$semBanco && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = mb_strtolower(post('email'));
    $senha = $_POST['senha'] ?? '';

    $tentativas = $_SESSION['tentativas'] ?? 0;
    if ($tentativas >= 5 && time() - ($_SESSION['ultima_tentativa'] ?? 0) < 60) {
        $erro = 'Muitas tentativas. Aguarde um minuto e tente novamente.';
    } else {
        $st = db()->prepare('SELECT id, senha_hash, ativo FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();
        if ($u && (int) $u['ativo'] === 1 && password_verify($senha, $u['senha_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int) $u['id'];
            unset($_SESSION['tentativas'], $_SESSION['ultima_tentativa']);
            if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
                    ->execute([password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
            }
            redirect('index.php');
        }
        $_SESSION['tentativas'] = $tentativas + 1;
        $_SESSION['ultima_tentativa'] = time();
        $erro = ($u && (int) $u['ativo'] !== 1) ? 'Usuário desativado. Procure o administrador.' : 'E-mail ou senha incorretos.';
    }
}

$temDemo = false;
if (!$semBanco) {
    $st = db()->query("SELECT COUNT(*) FROM usuarios WHERE email = 'estoque@minos.local'");
    $temDemo = (int) $st->fetchColumn() > 0;
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#2e1065">
    <title>Entrar · Minos</title>
    <link rel="icon" type="image/svg+xml" href="assets/img/logo.svg">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="auth">
    <form class="auth-card" method="post" autocomplete="on">
        <div class="auth-logo"><img src="assets/img/logo.svg" width="48" height="48" alt=""><span>Minos</span></div>
        <p class="lead">Controle de empréstimos de materiais. Entre com sua conta.</p>
        <?php foreach (pegar_flashes() as [$t, $m]): ?><div class="alert alert-<?= e($t) ?>"><?= e($m) ?></div><?php endforeach; ?>
        <?php if ($semBanco): ?>
            <div class="alert alert-error">Não foi possível conectar ao banco de dados. Verifique <code>includes/config.php</code>
                ou <a href="install.php">execute a instalação</a>.</div>
        <?php else: ?>
            <?php if ($erro): ?><div class="alert alert-error"><?= e($erro) ?></div><?php endif; ?>
            <?= csrf_field() ?>
            <div class="field"><label for="email">E-mail</label>
                <input type="email" id="email" name="email" required autofocus value="<?= e(post('email')) ?>"></div>
            <div class="field"><label for="senha">Senha</label>
                <input type="password" id="senha" name="senha" required></div>
            <button class="btn" type="submit">Entrar</button>
            <?php if ($temDemo): ?>
                <div class="demo"><strong>Contas de demonstração</strong> (senha <code>minos123</code>):<br>
                    estoque@minos.local · gestor@minos.local · funcionario@minos.local</div>
            <?php endif; ?>
        <?php endif; ?>
    </form>
</div>
</body>
</html>
