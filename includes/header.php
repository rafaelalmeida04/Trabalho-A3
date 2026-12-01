<?php
/** @var string $title */
$usuarioAtual = current_user();
$script = basename($_SERVER['SCRIPT_NAME'] ?? '');
$secaoAtual = $secao ?? strtok(str_replace(['_form', '_ver'], '', $script), '.');
if ($secaoAtual === 'material') { $secaoAtual = 'materiais'; }
if ($secaoAtual === 'emprestimo') { $secaoAtual = 'emprestimos'; }
if ($secaoAtual === 'usuario') { $secaoAtual = 'usuarios'; }

$pendentes = 0;
if ($usuarioAtual && can('operar_emprestimos')) {
    $pendentes = (int) db()->query("SELECT COUNT(*) FROM emprestimos WHERE status = 'solicitado'")->fetchColumn();
}

$menu = [
    ['index', 'index.php', 'Painel', 'home', true],
    ['materiais', 'materiais.php', 'Materiais', 'box', true],
    ['emprestimos', 'emprestimos.php', can('ver_todos') ? 'Empréstimos' : 'Meus empréstimos', 'swap', true],
    ['movimentacoes', 'movimentacoes.php', 'Histórico', 'history', can('ver_todos')],
    ['relatorios', 'relatorios.php', 'Relatórios', 'chart', can('ver_relatorios')],
    ['usuarios', 'usuarios.php', 'Usuários', 'users', can('gerenciar_usuarios')],
];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#5b21b6">
    <title><?= e(($title ?? 'Minos') . ' · Minos') ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/img/logo.svg">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="index.php">
            <img src="assets/img/logo.svg" alt="" width="36" height="36">
            <span>Minos</span>
        </a>
        <nav class="nav">
            <?php foreach ($menu as [$chave, $href, $rotulo, $ico, $visivel]): if (!$visivel) continue; ?>
                <a href="<?= $href ?>" class="<?= $secaoAtual === $chave ? 'active' : '' ?>">
                    <?= icon($ico) ?><span><?= e($rotulo) ?></span>
                    <?php if ($chave === 'emprestimos' && $pendentes > 0): ?>
                        <em class="nav-count" title="Solicitações pendentes"><?= $pendentes ?></em>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php if ($usuarioAtual): ?>
        <div class="sidebar-user">
            <div class="avatar"><?= e(mb_strtoupper(mb_substr($usuarioAtual['nome'], 0, 1))) ?></div>
            <div class="who">
                <strong><?= e($usuarioAtual['nome']) ?></strong>
                <small><?= e(PERFIS[$usuarioAtual['perfil']] ?? '') ?></small>
            </div>
            <a href="conta.php" title="Minha conta" class="icon-btn"><?= icon('user') ?></a>
            <a href="logout.php" title="Sair" class="icon-btn"><?= icon('logout') ?></a>
        </div>
        <?php endif; ?>
    </aside>
    <div class="backdrop" id="backdrop"></div>
    <div class="main">
        <header class="topbar">
            <button class="menu-btn" id="menuBtn" aria-label="Abrir menu"><?= icon('menu') ?></button>
            <h1><?= e($title ?? '') ?></h1>
            <div class="topbar-actions"><?= $acoesTopo ?? '' ?></div>
        </header>
        <main class="content">
            <?php foreach (pegar_flashes() as [$__flashTipo, $__flashMsg]): ?>
                <div class="alert alert-<?= e($__flashTipo) ?>"><?= e($__flashMsg) ?></div>
            <?php endforeach; ?>
