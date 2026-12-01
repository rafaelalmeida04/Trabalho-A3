<?php
require __DIR__ . '/includes/bootstrap.php';

$erros = [];
$jaInstalado = false;

try {
    if (db_instalado()) {
        $jaInstalado = (int) db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;
    }
} catch (Throwable $e) {
    // banco ainda não existe
}

if ($jaInstalado) {
    flash('info', 'O Minos já está instalado. Faça login.');
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome  = post('nome');
    $email = mb_strtolower(post('email'));
    $senha = $_POST['senha'] ?? '';
    $demo  = isset($_POST['demo']);

    if ($nome === '') $erros[] = 'Informe o nome do administrador.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $erros[] = 'Informe um e-mail válido.';
    if (strlen($senha) < 6) $erros[] = 'A senha deve ter pelo menos 6 caracteres.';

    if (!$erros) {
        try {
            if (db_driver() === 'mysql') {
                $srv = db_servidor();
                $nomeBanco = str_replace('`', '', (string) config('db_name'));
                $srv->exec("CREATE DATABASE IF NOT EXISTS `$nomeBanco` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            }

            $pdo = db();
            $arquivo = db_driver() === 'sqlite' ? 'schema.sqlite.sql' : 'schema.sql';
            $sql = file_get_contents(__DIR__ . '/database/' . $arquivo);
            $sql = preg_replace('/^--.*$/m', '', $sql);
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                $pdo->exec($stmt);
            }

            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, setor) VALUES (?, ?, ?, ?, ?)');
                $st->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), 'admin', 'Administração']);
                $adminId = (int) $pdo->lastInsertId();
                if ($demo) {
                    carregar_demo($pdo, $adminId);
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            $_SESSION['uid'] = $adminId;

            session_regenerate_id(true);
            flash('success', 'Minos instalado com sucesso! Bem-vindo(a), ' . $nome . '.');
            redirect('index.php');
        } catch (Throwable $e) {
            unset($_SESSION['uid']);
            $erros[] = 'Não foi possível instalar: ' . $e->getMessage();
        }
    }
}

function carregar_demo(PDO $pdo, int $adminId): void
{
    $hash = password_hash('minos123', PASSWORD_DEFAULT);
    $st = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, setor) VALUES (?, ?, ?, ?, ?)');
    $usuarios = [
        ['Ana Estoque', 'estoque@minos.local', 'estoque', 'Almoxarifado'],
        ['Gabriel Gestor', 'gestor@minos.local', 'gestor', 'Diretoria'],
        ['Fernanda Lima', 'funcionario@minos.local', 'funcionario', 'Manutenção'],
        ['Carlos Souza', 'carlos@minos.local', 'funcionario', 'Laboratório'],
    ];
    $ids = [];
    foreach ($usuarios as [$n, $em, $p, $s]) {
        $st->execute([$n, $em, $hash, $p, $s]);
        $ids[$p === 'funcionario' ? $em : $p] = (int) $pdo->lastInsertId();
    }
    $estoque = $ids['estoque'];
    $fernanda = $ids['funcionario@minos.local'];
    $carlos = $ids['carlos@minos.local'];

    $materiais = [
        ['FER-001', 'Furadeira de impacto', 'Furadeira 650W com maleta', 'Ferramentas', 'Prateleira A1', 4],
        ['FER-002', 'Parafusadeira a bateria', '12V, 2 baterias', 'Ferramentas', 'Prateleira A1', 3],
        ['FER-003', 'Jogo de chaves combinadas', '12 peças, 8–19 mm', 'Ferramentas', 'Gaveta A3', 6],
        ['ELE-001', 'Multímetro digital', 'True RMS', 'Eletrônicos', 'Armário B2', 5],
        ['ELE-002', 'Projetor multimídia', '3500 lumens, HDMI', 'Eletrônicos', 'Armário B1', 2],
        ['ELE-003', 'Notebook de apoio', 'i5, 8 GB RAM', 'Eletrônicos', 'Armário B1', 3],
        ['EPI-001', 'Capacete de segurança', 'Classe B, branco', 'EPI', 'Prateleira C1', 15],
        ['EPI-002', 'Óculos de proteção', 'Lente incolor', 'EPI', 'Prateleira C1', 20],
        ['ESC-001', 'Escada articulada', 'Alumínio, 12 degraus', 'Equipamentos', 'Depósito D', 2],
        ['LAB-001', 'Paquímetro digital', '150 mm', 'Laboratório', 'Gaveta L2', 4],
    ];
    $stM = $pdo->prepare(
        'INSERT INTO materiais (codigo, nome, descricao, categoria, localizacao, quantidade_total, quantidade_disponivel)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $mid = [];
    foreach ($materiais as [$c, $n, $d, $cat, $loc, $q]) {
        $stM->execute([$c, $n, $d, $cat, $loc, $q, $q]);
        $mid[$c] = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO movimentacoes (material_id, usuario_id, tipo, quantidade, descricao, criado_em)
                       VALUES (?, ?, 'cadastro', ?, ?, ?)")
            ->execute([$mid[$c], $adminId, $q, "Cadastro inicial de $n", date('Y-m-d H:i:s', strtotime('-40 days'))]);
    }

    // [material, usuário, qtd, status, dias atrás retirada, prazo (dias a partir da retirada), dias atrás devolução, extraviada, via solicitação]
    $emprestimos = [
        ['FER-001', $fernanda, 1, 'devolvido', 30, 7, 25, 0, 1],
        ['ELE-001', $carlos, 2, 'devolvido', 28, 5, 20, 0, 0],
        ['EPI-001', $fernanda, 3, 'devolvido', 20, 7, 12, 1, 0],
        ['ELE-002', $carlos, 1, 'devolvido', 15, 3, 13, 0, 1],
        ['FER-003', $fernanda, 1, 'devolvido', 12, 7, 6, 0, 0],
        ['ESC-001', $carlos, 1, 'ativo', 10, 5, null, 0, 0],
        ['FER-002', $fernanda, 1, 'ativo', 9, 4, null, 0, 1],
        ['ELE-003', $carlos, 1, 'ativo', 2, 7, null, 0, 0],
        ['EPI-002', $fernanda, 4, 'ativo', 1, 10, null, 0, 1],
        ['LAB-001', $carlos, 1, 'devolvido', 6, 3, 2, 0, 0],
    ];
    $stE = $pdo->prepare(
        "INSERT INTO emprestimos (material_id, usuario_id, registrado_por, quantidade, status, via_solicitacao,
             data_solicitacao, data_retirada, prazo_devolucao, data_devolucao, qtd_extraviada, observacao)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stMov = $pdo->prepare(
        'INSERT INTO movimentacoes (material_id, emprestimo_id, usuario_id, tipo, quantidade, descricao, criado_em)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($emprestimos as [$cod, $u, $q, $status, $diasRet, $prazo, $diasDev, $extr, $via]) {
        if (!isset($mid[$cod])) continue;
        $horasRet = $diasRet * 24;
        $horasSol = $horasRet + ($via ? 3 : 0);
        $prazoAtras = $diasRet - $prazo; // prazo = retirada + $prazo dias
        $dataDev = $diasDev !== null ? date('Y-m-d H:i:s', strtotime("-$diasDev days")) : null;
        $stE->execute([$mid[$cod], $u, $estoque, $q, $status, $via,
            date('Y-m-d H:i:s', strtotime("-$horasSol hours")),
            date('Y-m-d H:i:s', strtotime("-$horasRet hours")),
            date('Y-m-d', strtotime((-$prazoAtras) . ' days')),
            $dataDev, $extr, null]);
        $eid = (int) $pdo->lastInsertId();
        $dataRet = date('Y-m-d H:i:s', strtotime("-$horasRet hours"));
        $stMov->execute([$mid[$cod], $eid, $estoque, 'retirada', -$q, "Retirada de $q unidade(s)", $dataRet]);
        if ($status === 'ativo') {
            $pdo->prepare('UPDATE materiais SET quantidade_disponivel = quantidade_disponivel - ? WHERE id = ?')
                ->execute([$q, $mid[$cod]]);
        } else {
            $stMov->execute([$mid[$cod], $eid, $estoque, 'devolucao', $q - $extr, 'Devolução de ' . ($q - $extr) . ' unidade(s)', $dataDev]);
            if ($extr > 0) {
                $stMov->execute([$mid[$cod], $eid, $estoque, 'extravio', -$extr, "$extr unidade(s) extraviada(s)", $dataDev]);
                $pdo->prepare('UPDATE materiais SET quantidade_total = quantidade_total - ?, quantidade_disponivel = quantidade_disponivel - ? WHERE id = ?')
                    ->execute([$extr, $extr, $mid[$cod]]);
            }
        }
    }

    // Solicitação pendente
    $pdo->prepare(
        "INSERT INTO emprestimos (material_id, usuario_id, quantidade, status, via_solicitacao, prazo_devolucao, observacao)
         VALUES (?, ?, 1, 'solicitado', 1, ?, 'Preciso para a apresentação de sexta.')"
    )->execute([$mid['ELE-002'], $fernanda, date('Y-m-d', strtotime('+5 days'))]);
    $stMov->execute([$mid['ELE-002'], (int) $pdo->lastInsertId(), $fernanda, 'solicitacao', 0, 'Solicitação de 1 unidade(s)', date('Y-m-d H:i:s')]);
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalação · Minos</title>
    <link rel="icon" type="image/svg+xml" href="assets/img/logo.svg">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="auth">
    <form class="auth-card wide" method="post">
        <div class="auth-logo"><img src="assets/img/logo.svg" width="48" height="48" alt=""><span>Minos</span></div>
        <?php if (db_driver() === 'sqlite'): ?>
        <p class="lead">Bem-vindo! Vamos preparar o banco de dados local e criar o primeiro administrador.</p>
        <?php else: ?>
        <p class="lead">Instalação inicial: vamos criar o banco de dados <strong><?= e(config('db_name')) ?></strong>
            em <strong><?= e(config('db_host')) ?></strong> e o primeiro administrador.</p>
        <?php endif; ?>
        <?php foreach ($erros as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
        <?= csrf_field() ?>
        <div class="field"><label for="nome">Nome do administrador</label>
            <input type="text" id="nome" name="nome" required value="<?= e(post('nome')) ?>"></div>
        <div class="field"><label for="email">E-mail</label>
            <input type="email" id="email" name="email" required value="<?= e(post('email')) ?>"></div>
        <div class="field"><label for="senha">Senha</label>
            <input type="password" id="senha" name="senha" required minlength="6"></div>
        <div class="field"><label class="check"><input type="checkbox" name="demo" <?= ($_SERVER['REQUEST_METHOD'] !== 'POST' || isset($_POST['demo'])) ? 'checked' : '' ?>>
            Carregar dados de demonstração (materiais, usuários e empréstimos de exemplo)</label></div>
        <button class="btn" type="submit">Instalar o Minos</button>
        <p class="hint">As credenciais do banco ficam em <code>includes/config.php</code> (ou nas variáveis de ambiente <code>MINOS_DB_*</code>).</p>
    </form>
</div>
</body>
</html>
