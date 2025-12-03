<?php
session_start();
$db = new PDO('sqlite:notas.db');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$db->exec("CREATE TABLE IF NOT EXISTS usuarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT UNIQUE NOT NULL,
    senha TEXT NOT NULL
)");

$db->exec("CREATE TABLE IF NOT EXISTS historicos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER,
    semestre TEXT NOT NULL,
    dados TEXT NOT NULL,
    data_upload TEXT NOT NULL,
    FOREIGN KEY(usuario_id) REFERENCES usuarios(id)
)");

$mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'registrar') {
        $email = trim($_POST['email']);
        $senha = $_POST['senha'];
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        try {
            $stmt = $db->prepare("INSERT INTO usuarios (email, senha) VALUES (?, ?)");
            $stmt->execute([$email, $hash]);
            $_SESSION['usuario_id'] = $db->lastInsertId();
            $_SESSION['email'] = $email;
        } catch (Exception $e) {
            $mensagem = "E-mail já cadastrado!";
        }
    }

    if ($acao === 'login') {
        $email = trim($_POST['email']);
        $senha = $_POST['senha'];
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($senha, $user['senha'])) {
            $_SESSION['usuario_id'] = $user['id'];
            $_SESSION['email'] = $user['email'];
        } else {
            $mensagem = "E-mail ou senha incorretos!";
        }
    }

    if ($acao === 'upload' && isset($_SESSION['usuario_id'])) {
        $semestre = trim($_POST['semestre']);
        $dados = $_POST['historico'];
        $data = date('d/m/Y H:i');
        $stmt = $db->prepare("INSERT INTO historicos (usuario_id, semestre, dados, data_upload) VALUES (?, ?, ?, ?)");
        $stmt->execute([$_SESSION['usuario_id'], $semestre, $dados, $data]);
        $mensagem = "Histórico do semestre $semestre salvo com sucesso!";
    }

    if ($acao === 'logout') {
        session_destroy();
        header("Location: index.php");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Notas ADS</title>
    <style>
        body{font-family:Segoe UI,Arial,sans-serif;background:#f0f2f5;margin:0;padding:20px}
        .box{max-width:900px;margin:20px auto;background:white;padding:30px;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,0.1)}
        input,textarea,button{width:100%;padding:12px;margin:8px 0;border:1px solid #ddd;border-radius:8px;font-size:16px}
        button{background:#0066cc;color:white;cursor:pointer;border:none}
        button:hover{background:#0055aa}
        textarea{height:300px;resize:vertical;font-family:Consolas,monospace;font-size:14px}
        table{width:100%;border-collapse:collapse;margin:20px 0}
        th,td{border:1px solid #ddd;padding:10px;text-align:left}
        th{background:#0066cc;color:white}
        .aprovado{background:#d4edda;color:#155724}
        .reprovado{background:#f8d7da;color:#721c24}
        .cursando{background:#fff3cd;color:#856404}
        .logout{background:#dc3545;float:right}
        .msg{color:#0066cc;font-weight:bold;margin:10px 0}
    </style>
</head>
<body>

<?php if (!isset($_SESSION['usuario_id'])): ?>

<div class="box">
    <h1>Sistema de Notas - ADS</h1>
    <?php if($mensagem): ?><div class="msg"><?=htmlspecialchars($mensagem)?></div><?php endif; ?>

    <div style="display:flex;gap:20px">
        <div style="flex:1">
            <h2>Criar conta</h2>
            <form method="post">
                <input type="hidden" name="acao" value="registrar">
                <input type="email" name="email" placeholder="seu@email.com" required>
                <input type="password" name="senha" placeholder="Senha" required>
                <button type="submit">Registrar</button>
            </form>
        </div>
        <div style="flex:1">
            <h2>Fazer login</h2>
            <form method="post">
                <input type="hidden" name="acao" value="login">
                <input type="email" name="email" placeholder="seu@email.com" required>
                <input type="password" name="senha" placeholder="Senha" required>
                <button type="submit">Entrar</button>
            </form>
        </div>
    </div>
</div>

<?php else: ?>

<div class="box">
    <h1>Olá, <?=htmlspecialchars($_SESSION['email'])?>!</h1>
    <form method="post" style="display:inline">
        <button type="submit" name="acao" value="logout" class="logout">Sair</button>
    </form>
    <?php if($mensagem): ?><div class="msg"><?=$mensagem?></div><?php endif; ?>

    <h2>Colar histórico do SUAP</h2>
    <form method="post">
        <input type="hidden" name="acao" value="upload">
        <input type="text" name="semestre" placeholder="Ex: 2025.1" required>
        <textarea name="historico" placeholder="Cole aqui TODO o histórico do SUAP (Ctrl+A → Ctrl+C lá e Ctrl+V aqui)" required></textarea>
        <button type="submit">Salvar semestre</button>
    </form>

    <h2>Seus semestres salvos</h2>
    <?php
    $stmt = $db->prepare("SELECT * FROM historicos WHERE usuario_id = ? ORDER BY data_upload DESC");
    $stmt->execute([$_SESSION['usuario_id']]);
    $historicos = $stmt->fetchAll();

    if (empty($historicos)) {
        echo "<p>Nenhum histórico salvo ainda.</p>";
    } else {
        $semestres = [];
        foreach ($historicos as $h) {
            $semestres[] = $h['semestre'];
            echo "<h3>Semestre {$h['semestre']} - salvo em {$h['data_upload']}</h3>";
            echo "<table><tr><th>Disciplina</th><th>CH</th><th>Situação</th><th>Nota</th><th>Faltas</th></tr>";
            
            $linhas = array_filter(array_map('trim', explode("\n", $h['dados'])));
            $emTabela = false;
            
            foreach ($linhas as $l) {
                if (strpos($l, 'Disciplina') !== false && strpos($l, 'Situação') !== false) {
                    $emTabela = true;
                    continue;
                }
                if ($emTabela && strlen($l) > 30) {
                    $cols = preg_split('/\s{2,}/', $l);
                    if (count($cols) >= 5) {
                        $disciplina = trim($cols[0] . ' ' . ($cols[1]??'') . ' ' . ($cols[2]??''));
                        $ch = $cols[count($cols)-4];
                        $situacao = $cols[count($cols)-3];
                        $nota = $cols[count($cols)-2];
                        $faltas = $cols[count($cols)-1];
                        
                        $classe = strpos($situacao, 'Aprovado') !== false ? 'aprovado' : 
                                 (strpos($situacao, 'Reprovado') !== false || strpos($situacao, 'Rep ') !== false ? 'reprovado' : 'cursando');
                        
                        echo "<tr class='$classe'>
                            <td>$disciplina</td>
                            <td>$ch</td>
                            <td>$situacao</td>
                            <td>$nota</td>
                            <td>$faltas</td>
                        </tr>";
                    }
                }
            }
            echo "</table><hr>";
        }
        
        echo "<h3>Semestres concluídos:</h3>";
        echo "<ul>";
        foreach (array_unique($semestres) as $s) echo "<li><b>$s</b></li>";
        echo "</ul>";
    }
    ?>
</div>
<?php endif; ?>

</body>
</html>