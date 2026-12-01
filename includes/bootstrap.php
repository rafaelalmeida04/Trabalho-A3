<?php
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('minos_sid');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

const PERFIS = [
    'admin'       => 'Administrador',
    'gestor'      => 'Gestor',
    'estoque'     => 'Responsável pelo estoque',
    'funcionario' => 'Funcionário',
];

const PERMISSOES = [
    'gerenciar_usuarios'  => ['admin'],
    'gerenciar_materiais' => ['admin', 'estoque'],
    'operar_emprestimos'  => ['admin', 'estoque'],
    'ver_relatorios'      => ['admin', 'gestor', 'estoque'],
    'ver_todos'           => ['admin', 'gestor', 'estoque'],
];

const TIPOS_MOV = [
    'cadastro'     => 'Cadastro',
    'entrada'      => 'Entrada',
    'ajuste'       => 'Ajuste de inventário',
    'retirada'     => 'Retirada',
    'devolucao'    => 'Devolução',
    'extravio'     => 'Extravio',
    'solicitacao'  => 'Solicitação',
    'recusa'       => 'Recusa',
    'cancelamento' => 'Cancelamento',
    'prorrogacao'  => 'Prorrogação',
    'edicao'       => 'Edição',
    'inativacao'   => 'Inativação',
];

/* ---------------------------------------------------------------- config / db */

function config(string $chave, $padrao = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
    }
    return $cfg[$chave] ?? $padrao;
}

function pdo_opcoes(): array
{
    return [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
}

/** Conexão com o servidor MySQL sem selecionar banco (usada na instalação). */
function db_servidor(): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', config('db_host'), config('db_port'));
    $pdo = new PDO($dsn, config('db_user'), config('db_pass'), pdo_opcoes());
    $pdo->exec("SET time_zone = '-03:00'");
    return $pdo;
}

function db_driver(): string
{
    return config('db_driver') === 'sqlite' ? 'sqlite' : 'mysql';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null && db_driver() === 'sqlite') {
        $caminho = (string) config('sqlite_path');
        if (!is_dir(dirname($caminho))) {
            mkdir(dirname($caminho), 0775, true);
        }
        $pdo = new PDO('sqlite:' . $caminho, null, null, pdo_opcoes());
        $pdo->setAttribute(PDO::ATTR_TIMEOUT, 10);
        $pdo->exec('PRAGMA foreign_keys = ON');
        // funções equivalentes às do MySQL usadas nas consultas
        $funcoes = [
            'NOW'     => static fn() => date('Y-m-d H:i:s'),
            'CURDATE' => static fn() => date('Y-m-d'),
        ];
        foreach ($funcoes as $nome => $fn) {
            if (method_exists($pdo, 'createFunction')) {
                $pdo->createFunction($nome, $fn, 0);
            } else {
                $pdo->sqliteCreateFunction($nome, $fn, 0);
            }
        }
    }
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            config('db_host'), config('db_port'), config('db_name')
        );
        $pdo = new PDO($dsn, config('db_user'), config('db_pass'), pdo_opcoes());
        $pdo->exec("SET time_zone = '-03:00'");
    }
    return $pdo;
}

/* Fragmentos de SQL que diferem entre MySQL e SQLite */

/** Diferença ($fim - $inicio) em horas. */
function sql_horas(string $inicio, string $fim): string
{
    return db_driver() === 'sqlite'
        ? "((julianday($fim) - julianday($inicio)) * 24)"
        : "TIMESTAMPDIFF(HOUR, $inicio, $fim)";
}

/** Diferença ($fim - $inicio) em minutos. */
function sql_minutos(string $inicio, string $fim): string
{
    return db_driver() === 'sqlite'
        ? "((julianday($fim) - julianday($inicio)) * 1440)"
        : "TIMESTAMPDIFF(MINUTE, $inicio, $fim)";
}

/** Diferença ($fim - $inicio) em dias, para colunas DATE. */
function sql_dias(string $inicio, string $fim): string
{
    return db_driver() === 'sqlite'
        ? "(julianday($fim) - julianday($inicio))"
        : "DATEDIFF($fim, $inicio)";
}

/** Trava de linha dentro de transação (o SQLite já trava o banco inteiro na escrita). */
function sql_lock(): string
{
    return db_driver() === 'sqlite' ? '' : ' FOR UPDATE';
}

function db_instalado(): bool
{
    try {
        db()->query('SELECT 1 FROM usuarios LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/* ---------------------------------------------------------------- utilidades */

function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'][] = [$tipo, $mensagem];
}

function pegar_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function post(string $chave, string $padrao = ''): string
{
    $v = $_POST[$chave] ?? $padrao;
    return is_string($v) ? trim($v) : $padrao;
}

function get(string $chave, string $padrao = ''): string
{
    $v = $_GET[$chave] ?? $padrao;
    return is_string($v) ? trim($v) : $padrao;
}

function fmt_dt(?string $dt): string
{
    return $dt ? date('d/m/Y H:i', strtotime($dt)) : '—';
}

function fmt_d(?string $d): string
{
    return $d ? date('d/m/Y', strtotime($d)) : '—';
}

function fmt_num($n, int $casas = 0): string
{
    return number_format((float) $n, $casas, ',', '.');
}

function data_valida(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

/* ---------------------------------------------------------------- CSRF */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $enviado = $_POST['_csrf'] ?? '';
    if (!is_string($enviado) || !hash_equals($_SESSION['csrf'] ?? '', $enviado)) {
        http_response_code(419);
        exit('Sessão expirada ou requisição inválida. Volte e tente novamente.');
    }
}

/* ---------------------------------------------------------------- autenticação */

function current_user(): ?array
{
    static $carregado = false;
    static $usuario = null;
    if (!$carregado) {
        $carregado = true;
        if (!empty($_SESSION['uid'])) {
            $st = db()->prepare('SELECT id, nome, email, perfil, setor, ativo FROM usuarios WHERE id = ?');
            $st->execute([(int) $_SESSION['uid']]);
            $row = $st->fetch();
            if ($row && (int) $row['ativo'] === 1) {
                $usuario = $row;
            } else {
                unset($_SESSION['uid']);
            }
        }
    }
    return $usuario;
}

function uid(): ?int
{
    $u = current_user();
    return $u ? (int) $u['id'] : null;
}

function require_login(): array
{
    if (!db_instalado()) {
        redirect('install.php');
    }
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    return $u;
}

function can(string $permissao): bool
{
    $u = current_user();
    return $u !== null && in_array($u['perfil'], PERMISSOES[$permissao] ?? [], true);
}

function require_can(string $permissao): void
{
    require_login();
    if (!can($permissao)) {
        negar();
    }
}

function negar(): void
{
    http_response_code(403);
    $title = 'Acesso negado';
    require __DIR__ . '/header.php';
    echo '<div class="card empty"><h2>Acesso negado</h2><p>Seu perfil não tem permissão para acessar esta página.</p>'
        . '<a class="btn" href="index.php">Voltar ao painel</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}

/* ---------------------------------------------------------------- domínio */

function registrar_mov(string $tipo, ?int $materialId, ?int $emprestimoId, int $quantidade, string $descricao): void
{
    $st = db()->prepare(
        'INSERT INTO movimentacoes (material_id, emprestimo_id, usuario_id, tipo, quantidade, descricao)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $st->execute([$materialId, $emprestimoId, uid(), $tipo, $quantidade, mb_substr($descricao, 0, 255)]);
}

/** Retorna [rótulo, classe CSS] do status do empréstimo, considerando atraso. */
function status_emprestimo(array $emp): array
{
    $hoje = date('Y-m-d');
    switch ($emp['status']) {
        case 'solicitado':
            return ['Solicitado', 'warn'];
        case 'ativo':
            return $emp['prazo_devolucao'] < $hoje ? ['Atrasado', 'danger'] : ['Em andamento', 'info'];
        case 'devolvido':
            if ((int) $emp['qtd_extraviada'] > 0) {
                return ['Devolvido c/ perda', 'danger-soft'];
            }
            if ($emp['data_devolucao'] && substr($emp['data_devolucao'], 0, 10) > $emp['prazo_devolucao']) {
                return ['Devolvido c/ atraso', 'warn-soft'];
            }
            return ['Devolvido', 'ok'];
        case 'recusado':
            return ['Recusado', 'muted'];
        case 'cancelado':
            return ['Cancelado', 'muted'];
    }
    return [$emp['status'], 'muted'];
}

function badge(string $rotulo, string $classe): string
{
    return '<span class="badge badge-' . e($classe) . '">' . e($rotulo) . '</span>';
}

function dias_atraso(string $prazo): int
{
    $diff = (new DateTime($prazo))->diff(new DateTime(date('Y-m-d')));
    return $diff->invert ? 0 : (int) $diff->days;
}

/* ---------------------------------------------------------------- paginação */

function paginar(int $total, int $porPagina = 20): array
{
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min(max(1, (int) ($_GET['p'] ?? 1)), $paginas);
    return [$pagina, $paginas, ($pagina - 1) * $porPagina, $porPagina];
}

function links_paginacao(int $pagina, int $paginas): string
{
    if ($paginas <= 1) {
        return '';
    }
    $html = '<nav class="pagination">';
    for ($i = 1; $i <= $paginas; $i++) {
        if ($paginas > 10 && $i > 2 && $i < $paginas - 1 && abs($i - $pagina) > 2) {
            if ($i === 3 || $i === $paginas - 2) {
                $html .= '<span>…</span>';
            }
            continue;
        }
        $q = array_merge($_GET, ['p' => $i]);
        $cls = $i === $pagina ? ' class="active"' : '';
        $html .= '<a' . $cls . ' href="?' . e(http_build_query($q)) . '">' . $i . '</a>';
    }
    return $html . '</nav>';
}

/* ---------------------------------------------------------------- CSV */

function csv_download(string $arquivo, array $cabecalho, iterable $linhas): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $arquivo . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM para o Excel reconhecer UTF-8
    fputcsv($out, $cabecalho, ';', '"', '');
    foreach ($linhas as $l) {
        fputcsv($out, array_values($l), ';', '"', '');
    }
    fclose($out);
    exit;
}

/* ---------------------------------------------------------------- ícones */

function icon(string $nome): string
{
    $p = [
        'home'    => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'box'     => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
        'swap'    => '<path d="M7 4 3 8l4 4M3 8h14M17 20l4-4-4-4M21 16H7"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
        'chart'   => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'users'   => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 9M22 21a7 7 0 0 0-4-6.3"/>',
        'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'logout'  => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H3"/>',
        'plus'    => '<path d="M12 5v14M5 12h14"/>',
        'search'  => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'alert'   => '<path d="M12 3 2 21h20z"/><path d="M12 10v4M12 18h.01"/>',
        'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check'   => '<path d="m4 12 5 5L20 6"/>',
        'download'=> '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
        'menu'    => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'inbox'   => '<path d="M3 13h5l1 3h6l1-3h5"/><path d="M5 5h14l2 8v6H3v-6z"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$nome] ?? '') . '</svg>';
}
