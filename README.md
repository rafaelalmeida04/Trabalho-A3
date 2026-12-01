<p align="center">
  <img src="assets/img/logo.svg" width="96" alt="Minos">
</p>

<h1 align="center">Minos</h1>
<p align="center"><strong>Sistema de gestão de empréstimos de materiais</strong><br>
HTML · CSS · JavaScript · PHP · MySQL</p>

---

O **Minos** resolve a falta de controle sobre empréstimos de materiais do estoque: quem retirou o quê,
quando devolve, o que está atrasado, o que foi perdido e se o estoque físico bate com o registrado.

## Canvas de Produto

| Bloco | Como o Minos atende |
|---|---|
| **Problema** | Falta de controle sobre empréstimos, atrasos, perdas, divergência de estoque e demora para consultar disponibilidade. |
| **Personas** | **Responsável pelo estoque** (registra retiradas/devoluções), **Funcionário** (solicita e acompanha), **Gestor** (acompanha indicadores), **Administrador** (usuários e permissões). |
| **Solução** | Cadastro e consulta de materiais, registro de retiradas com quantidade, responsável e prazo, devoluções, solicitações, relatórios de movimentação e atrasos, histórico completo. |
| **Indicadores** | Perdas (extravios), taxa de devolução no prazo, tempo de atendimento, precisão do estoque, atrasos atuais, duração média dos empréstimos — tudo em **Relatórios**. |
| **Dados** | Código, nome, descrição, categoria, localização, quantidades total/disponível; responsável, data/hora da retirada, prazo, devolução, situação; histórico de movimentações. |
| **Plataformas** | HTML, CSS, JavaScript, PHP 7.4+ (PDO) e MySQL 5.7+/MariaDB, acessado pelo navegador. |

## Funcionalidades

- **Painel** com itens disponíveis, empréstimos ativos, atrasados, solicitações pendentes, estoque baixo e últimas movimentações.
- **Materiais**: cadastro, edição, busca, filtro por categoria/disponibilidade, barra de disponibilidade, inativação e exportação CSV.
- **Ajuste de inventário**: alterar a quantidade total registra *entrada* ou *ajuste* (conferência física, descarte, correção) no histórico.
- **Empréstimos**: retirada imediata (estoque) ou **solicitação** (funcionário) → aprovar/recusar → devolução com registro de **extravios** → prorrogação de prazo.
- Baixa de estoque **atômica** (sem emprestar mais do que existe, mesmo com acessos simultâneos).
- **Histórico de movimentações** filtrável por tipo, material, período e texto, com exportação CSV.
- **Relatórios** com os indicadores do canvas, rankings (materiais mais emprestados, ocorrências por pessoa), por categoria e por dia.
- **Usuários e permissões** por perfil; troca de senha.
- Segurança: senhas com `password_hash`, proteção CSRF, consultas preparadas (PDO), escape de saída, sessão regenerada no login e limite de tentativas.
- Interface roxa, responsiva (funciona no celular) e com versão para impressão.

### Perfis

| Perfil | Pode |
|---|---|
| Administrador | Tudo, incluindo gerenciar usuários |
| Responsável pelo estoque | Materiais, empréstimos, devoluções, aprovações, histórico e relatórios |
| Gestor | Ver tudo (painel, empréstimos, histórico, relatórios) e solicitar materiais |
| Funcionário | Consultar materiais, solicitar e acompanhar os próprios empréstimos |

## Baixar para Windows (executável)

Vá em **[Releases](https://github.com/PedrinU/Minos/releases/latest)**, baixe `Minos-Windows.zip`,
extraia e dê dois cliques em **Minos.exe**. Não precisa instalar PHP, MySQL nem XAMPP: o executável
usa um banco SQLite local (`www/data/minos.db`). Ideal para um computador só; para vários usuários em rede, use a versão web abaixo.

O executável é gerado automaticamente pelo GitHub Actions (com [PHP Desktop](https://github.com/cztomczak/phpdesktop))
sempre que uma tag `v*` é publicada, depois de passar pelos testes automáticos.

## Como rodar (versão web)

### Opção 1 — XAMPP / WAMP / Laragon

1. Copie a pasta do projeto para `htdocs/minos` (XAMPP) ou equivalente.
2. Inicie o Apache e o MySQL.
3. Se o seu MySQL tiver senha ou usuário diferente de `root` sem senha, ajuste `includes/config.php`.
4. Acesse `http://localhost/minos/` — você será levado à **instalação**, que cria o banco `minos`,
   as tabelas e o primeiro administrador. Marque *dados de demonstração* para testar com exemplos.

### Opção 2 — Docker

```bash
docker compose up -d
```

Acesse `http://localhost:8080` e siga a instalação.

### Opção 3 — servidor embutido do PHP

```bash
php -S localhost:8000
```

(com um MySQL rodando e configurado em `includes/config.php`).

### Contas de demonstração

Se você marcou os dados de demonstração, todas usam a senha `minos123`:
`estoque@minos.local`, `gestor@minos.local`, `funcionario@minos.local`.

## Estrutura

```
minos/
├── index.php              Painel
├── materiais.php          Catálogo e consulta de disponibilidade
├── material_form.php      Cadastro/edição/ajuste de inventário
├── material_ver.php       Detalhes e histórico do material
├── emprestimos.php        Lista por situação (ativos, atrasados, solicitações…)
├── emprestimo_form.php    Nova retirada ou solicitação
├── emprestimo_ver.php     Aprovar, recusar, devolver, prorrogar
├── movimentacoes.php      Histórico geral
├── relatorios.php         Indicadores de resultado
├── usuarios.php / usuario_form.php / conta.php
├── install.php / login.php / logout.php
├── includes/              bootstrap (helpers, auth, CSRF), config, layout
├── database/schema.sql    Esquema do banco
└── assets/                CSS (tema roxo), JS e logo
```

## Licença

MIT
