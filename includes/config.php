<?php
/**
 * Configuração do Minos.
 * Os valores podem ser sobrescritos por variáveis de ambiente (útil no Docker).
 *
 * Banco de dados:
 *  - mysql  (padrão): servidor MySQL/MariaDB, ideal para vários usuários em rede.
 *  - sqlite: arquivo local data/minos.db, usado na versão executável (Minos.exe).
 *    A versão executável é detectada pela presença do arquivo data/.desktop.
 */
$env = static function (string $nome, string $padrao): string {
    $v = getenv($nome);
    return ($v === false) ? $padrao : $v;
};

$raiz = dirname(__DIR__);

return [
    'db_driver'         => $env('MINOS_DB_DRIVER', is_file($raiz . '/data/.desktop') ? 'sqlite' : 'mysql'),
    'sqlite_path'       => $env('MINOS_SQLITE_PATH', $raiz . '/data/minos.db'),
    'db_host'           => $env('MINOS_DB_HOST', '127.0.0.1'),
    'db_port'           => $env('MINOS_DB_PORT', '3306'),
    'db_name'           => $env('MINOS_DB_NAME', 'minos'),
    'db_user'           => $env('MINOS_DB_USER', 'root'),
    'db_pass'           => $env('MINOS_DB_PASS', ''),
    // Prazo padrão (em dias) sugerido para devolução
    'prazo_padrao_dias' => (int) $env('MINOS_PRAZO_PADRAO', '7'),
];
