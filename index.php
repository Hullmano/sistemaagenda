<?php
// index.php
// Garante que o relógio do sistema use o fuso horário oficial de Brasília
date_default_timezone_set('America/Sao_Paulo');

require_once 'db.php';

// 1. Captura e limpa a URL enviada pelo .htaccess
$url = isset($_GET['url']) ? trim($_GET['url'], '/') : '';

if ($url === '') {
    echo "<h1>Bem-vindo ao SaaS de Barbearias (Landing Page)</h1>";
    exit;
}

// 2. Quebra a URL por barras para identificar os comandos
// Ex no Droplet: barbearia_do_tiao/admin/servicos
// $partes[0] = 'barbearia_do_tiao'
// $partes[1] = 'admin'
// $partes[2] = 'servicos'
$partes = explode('/', $url);
$slug_filtrado = $partes[0] ?? ''; 

 // Área exclusiva do administrador geral do SaaS.
if ($slug_filtrado === 'plataforma') {

    require_once __DIR__ . '/helpers/auth_plataforma.php';

    if (count($partes) > 2) {
        http_response_code(404);
        exit('Página não encontrada.');
    }

    $acaoPlataforma = $partes[1] ?? '';

    if ($acaoPlataforma === 'login') {
        include __DIR__ . '/views/plataforma_login.php';
        exit;
    }

    if ($acaoPlataforma === '') {
        $adminPlataforma = exigirAdministradorPlataforma();

        include __DIR__ . '/views/plataforma_painel.php';
        exit;
    }

    if ($acaoPlataforma === 'nova') {
        $adminPlataforma = exigirAdministradorPlataforma();

        include __DIR__ . '/views/plataforma_barbearia_form.php';
        exit;
    }
    if ($acaoPlataforma === 'editar') {
        $adminPlataforma = exigirAdministradorPlataforma();

        $barbeariaId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($barbeariaId === false || $barbeariaId === null) {
            http_response_code(400);
            exit('Identificador da barbearia inválido.');
        }

        $db = Database::getConnection();

        $stmt = $db->prepare("
            SELECT id, nome, slug, whatsapp_num, ativo
            FROM barbearias
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$barbeariaId]);
        $barbearia = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$barbearia) {
            http_response_code(404);
            exit('Barbearia não encontrada.');
        }

        include __DIR__ . '/views/plataforma_barbearia_editar.php';
        exit;
    }

    http_response_code(404);
    exit('Página não encontrada.');
}

// 3. Busca a barbearia ativa no banco de dados do Droplet
$db = \Database::getConnection();
$stmt = $db->prepare("SELECT id, nome, whatsapp_num, logo_arquivo FROM barbearias WHERE slug = ? AND ativo = 1 LIMIT 1");
$stmt->execute([$slug_filtrado]);
$barbearia = $stmt->fetch();

if ($barbearia) {
    $barbearia_id = $barbearia['id'];
    $barbearia_nome = $barbearia['nome'];

    // 4. VALIDAÇÃO DE ROTAS ADMINISTRATIVAS
    // Verifica se o segundo segmento da URL existe e é estritamente 'admin'
    // Ex: /agenda/barbearia_do_tiao/admin
    if (isset($partes[1]) && $partes[1] === 'admin') {

        require_once __DIR__ . '/helpers/auth.php';

        iniciarSessaoAdmin();

        $sub_acao = $partes[2] ?? '';

        // A tela de login pode ser acessada sem autenticação.
        if ($sub_acao === 'login') {
            $usuario = usuarioLogado();
            if (
                $usuario &&
                (int) $usuario['barbearia_id'] === (int) $barbearia_id
            ) {
                header(
                    'Location: /agenda/' .
                    rawurlencode($slug_filtrado) .
                    '/admin'
                );
                exit;
            }
            include __DIR__ . '/views/admin_login.php';
            exit;
        }

        // Todas as demais páginas administrativas exigem login.
        $usuario = usuarioLogado();
        if (!$usuario) {
            header(
                'Location: /agenda/' .
                rawurlencode($slug_filtrado) .
                '/admin/login'
            );
            exit;
        }

        // Impede acesso administrativo a outra barbearia.
        if ((int) $usuario['barbearia_id'] !== (int) $barbearia_id) {
            http_response_code(403);
            exit('Acesso negado a esta barbearia.');
        }

        // Áreas restritas ao proprietário.
        $rotas_dono = ['horarios', 'whatsapp', 'financeiro', 'clientes', 'personalizacao'];

        if (
            in_array($sub_acao, $rotas_dono, true) &&
            $usuario['nivel'] !== 'dono'
        ) {
            http_response_code(403);
            exit('Esta área é exclusiva do proprietário.');
        }
        // Gerenciamento de barbeiros: exclusivo do proprietário.
        if ($sub_acao === 'barbeiros') {
            if ($usuario['nivel'] !== 'dono') {
                http_response_code(403);
                exit('Acesso não autorizado.');
            }
            include __DIR__ . '/views/admin_barbeiros.php';
            exit;
        }
        // Cadastro de barbeiros: exclusivo do proprietário.
        if ($sub_acao === 'barbeiros-novo') {
            if ($usuario['nivel'] !== 'dono') {
                http_response_code(403);
                exit('Acesso não autorizado.');
            }

            include __DIR__ . '/views/admin_barbeiro_form.php';
            exit;
        }

        // Edição de barbeiros: exclusiva do proprietário.
        if ($sub_acao === 'barbeiros-editar') {
                if ($usuario['nivel'] !== 'dono') {
                    http_response_code(403);
                    exit('Acesso não autorizado.');
                }

                $barbeiroId = filter_input(
                    INPUT_GET,
                    'id',
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );

                if ($barbeiroId === false || $barbeiroId === null) {
                    http_response_code(400);
                    exit('Identificador do barbeiro inválido.');
                }

                $db = Database::getConnection();

                $stmt = $db->prepare("
                    SELECT id, nome, email, ativo
                    FROM usuarios
                    WHERE id = ?
                    AND barbearia_id = ?
                    AND nivel = 'barbeiro'
                    LIMIT 1
                ");

                $stmt->execute([
                    $barbeiroId,
                    (int)$usuario['barbearia_id']
                ]);

                $barbeiro = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$barbeiro) {
                    http_response_code(404);
                    exit('Barbeiro não encontrado.');
                }

                include __DIR__ . '/views/admin_barbeiro_editar.php';
                exit;
        }

        if ($sub_acao === 'servicos') {
            include __DIR__ . '/views/admin_servicos.php';
        } elseif ($sub_acao === 'mensagens') {
            include __DIR__ . '/views/admin_mensagens.php';
        } elseif ($sub_acao === 'personalizacao') {
            include __DIR__ . '/views/admin_personalizacao.php';
        } elseif ($sub_acao === 'horarios') {
            include __DIR__ . '/views/admin_horarios.php';
        } elseif ($sub_acao === 'whatsapp') {
            include __DIR__ . '/views/admin_whatsapp.php';
        } elseif ($sub_acao === 'financeiro') {
            include __DIR__ . '/views/admin_financeiro.php';
        } elseif ($sub_acao === 'clientes') {
            include __DIR__ . '/views/admin_clientes.php';
        } elseif ($sub_acao === 'meu-financeiro') {
            include __DIR__ . '/views/barbeiro_financeiro.php';
        } elseif ($sub_acao === '') {
            include __DIR__ . '/views/admin_painel.php';
        } else {
            http_response_code(404);
            exit('Página não encontrada.');
        }
        } elseif (
            count($partes) === 3 &&
            ($partes[1] ?? '') === 'meu-perfil' &&
            ($partes[2] ?? '') === 'verificar'
        ) {
            // Exibe a tela de verificação do código.
            // Ainda não realiza autenticação.
            require_once __DIR__ . '/views/cliente_perfil_verificar.php';
            exit;
        } elseif (
            isset($partes[1]) &&
            $partes[1] === 'meu-perfil' &&
            count($partes) === 2
        ) {
            require_once __DIR__ . '/helpers/auth_cliente.php';

            $clienteAutenticado = obterClienteAutenticado(
                (int)$barbearia_id
            );

            if ($clienteAutenticado !== null) {
                include __DIR__ . '/views/cliente_perfil.php';
            } else {
                include __DIR__ . '/views/cliente_perfil_login.php';
            }

            exit;
        } elseif (isset($partes[1]) && $partes[1] === 'agendamento') {

            // Página pública de consulta individual de agendamento.
            // O token será validado dentro da página.
            if (
                count($partes) !== 3 ||
                !preg_match('/^[a-f0-9]{64}$/', $partes[2])
            ) {
                http_response_code(404);
                exit('Agendamento não encontrado.');
            }

            // Evita exposição do token a sites externos e caches.
            header('Referrer-Policy: no-referrer');
            header('Cache-Control: no-store, private');
            header('X-Robots-Tag: noindex, nofollow');

            $tokenConsulta = $partes[2];

            include __DIR__ . '/views/cliente_consultar_agendamento.php';
            exit;

        } elseif (count($partes) === 1) {

            include __DIR__ . '/views/cliente_agendamento.php';

        } else {

            http_response_code(404);
            exit('Página não encontrada.');

        }

} else {
    http_response_code(404);
    echo "<h1>404 - Barbearia não encontrada</h1>";
    echo "<p>O link que você acessou não existe no nosso servidor de produção.</p>";
}
