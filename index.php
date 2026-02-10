<?php
error_reporting(E_ALL);
ini_set('display_errors', 0); 

$db_config = [
    'host' => 'mysql-16529156-uped-419c.e.aivencloud.com',
    'port' => 14086,
    'user' => 'avnadmin',
    'pass' => 'AVNS_gbkKmZWVZapTrEspfyM',
    'name' => 'don_bosco_connect'
];

try {
    $dsn = "mysql:host={$db_config['host']};port={$db_config['port']};dbname={$db_config['name']};charset=utf8mb4";
    $pdo = new PDO($dsn, $db_config['user'], $db_config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false
    ]);
} catch (PDOException $e) { $db_error = "Error: " . $e->getMessage(); }

$es_martes = (date('w') == 2);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
    header('Content-Type: application/json');
    $input = json_decode(file_get_contents('php://input'), true);
    try {
        switch ($_GET['action']) {
            case 'login':
                $stmt = $pdo->prepare("SELECT id, usuario, rol FROM usuarios WHERE usuario = ? AND password_hash = ?");
                $stmt->execute([$input['usuario'], $input['password']]);
                $user = $stmt->fetch();
                echo json_encode(['success' => (bool)$user, 'user' => $user]);
                break;

            case 'get_dashboard':
                $saldo = $pdo->query("SELECT SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE -monto END) as s FROM finanzas")->fetch()['s'] ?? 0;
                $jov_total = $pdo->query("SELECT COUNT(*) as t FROM jovenes WHERE estado = 'activo'")->fetch()['t'];
                
                // Bitácora limitada a los últimos 3
                $bitacora = $pdo->query("
                    SELECT s.id_sesion, s.fecha, s.acta_decisiones,
                    COUNT(CASE WHEN a.asistio = 1 THEN 1 END) AS si_cnt,
                    COUNT(CASE WHEN a.asistio = 0 THEN 1 END) AS no_cnt,
                    COALESCE((SELECT GROUP_CONCAT(j.nombre SEPARATOR '\n') FROM asistencia a2 JOIN jovenes j ON a2.id_joven = j.id_joven WHERE a2.id_sesion = s.id_sesion AND a2.asistio = 1), 'Nadie') as lista_si,
                    COALESCE((SELECT GROUP_CONCAT(CONCAT('• ', j.nombre, ': ', IFNULL(a2.motivo_inasistencia, 'N/A')) SEPARATOR '\n') FROM asistencia a2 JOIN jovenes j ON a2.id_joven = j.id_joven WHERE a2.id_sesion = s.id_sesion AND a2.asistio = 0), 'Nadie') as lista_no
                    FROM sesiones s LEFT JOIN asistencia a ON s.id_sesion = a.id_sesion 
                    GROUP BY s.id_sesion ORDER BY s.fecha DESC LIMIT 3
                ")->fetchAll();

                // Últimas 5 finanzas
                $finanzas = $pdo->query("SELECT * FROM finanzas ORDER BY id_finanza DESC LIMIT 5")->fetchAll();
                
                echo json_encode([
                    'saldo' => (float)$saldo, 
                    'bitacora' => $bitacora, 
                    'finanzas' => $finanzas,
                    'jovenes_total' => (int)$jov_total, 
                    'es_martes' => $es_martes
                ]);
                break;

            case 'save_full_asistencia':
                $pdo->beginTransaction();
                $stmtS = $pdo->prepare("INSERT INTO sesiones (fecha, acta_decisiones, creado_por) VALUES (CURDATE(), ?, ?)");
                $stmtS->execute([$input['acta'], $input['user_id']]);
                $id_sesion = $pdo->lastInsertId();
                foreach ($input['asistencias'] as $id_j => $det) {
                    $stmtA = $pdo->prepare("INSERT INTO asistencia (id_sesion, id_joven, asistio, fecha_asistencia, motivo_inasistencia) VALUES (?, ?, ?, CURDATE(), ?)");
                    $stmtA->execute([$id_sesion, $id_j, $det['asistio'], $det['motivo']]);
                }
                $pdo->commit();
                echo json_encode(['success' => true]);
                break;

            case 'get_data_full':
                $jov = $pdo->query("SELECT * FROM jovenes WHERE estado = 'activo' ORDER BY nombre ASC")->fetchAll();
                $eve = $pdo->query("SELECT * FROM eventos WHERE fecha_evento >= CURDATE() ORDER BY fecha_evento ASC LIMIT 10")->fetchAll();
                echo json_encode(['jovenes' => $jov, 'eventos' => $eve]);
                break;

            case 'add_joven':
                $stmt = $pdo->prepare("INSERT INTO jovenes (nombre, whatsapp, edad, fecha_nacimiento, estado) VALUES (?, ?, ?, ?, 'activo')");
                echo json_encode(['success' => $stmt->execute([$input['nombre'], $input['whatsapp'], $input['edad'], $input['nac']])]);
                break;

            case 'edit_joven':
                $stmt = $pdo->prepare("UPDATE jovenes SET nombre=?, whatsapp=?, edad=?, fecha_nacimiento=? WHERE id_joven=?");
                echo json_encode(['success' => $stmt->execute([$input['nombre'], $input['whatsapp'], $input['edad'], $input['nac'], $input['id']])]);
                break;

            case 'delete_joven':
                $stmt = $pdo->prepare("UPDATE jovenes SET estado='inactivo' WHERE id_joven=?");
                echo json_encode(['success' => $stmt->execute([$input['id']])]);
                break;

            case 'add_evento':
                $stmt = $pdo->prepare("INSERT INTO eventos (titulo, fecha_evento, descripcion) VALUES (?, ?, ?)");
                echo json_encode(['success' => $stmt->execute([$input['titulo'], $input['fecha'], $input['desc']])]);
                break;

            case 'add_finanza':
                $stmt = $pdo->prepare("INSERT INTO finanzas (tipo, monto, detalle, fecha) VALUES (?, ?, ?, CURDATE())");
                echo json_encode(['success' => $stmt->execute([$input['tipo'], $input['monto'], $input['detalle']])]);
                break;
        }
    } catch (Exception $e) { if($pdo->inTransaction()) $pdo->rollBack(); echo json_encode(['error' => $e->getMessage()]); }
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Don Bosco Connect</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --red: #CB333B; --blue: #005696; --yellow: #FFD100; --bg: #f8fafc; }
        body { font-family: 'Outfit', sans-serif; background: var(--bg); margin: 0; padding-bottom: 100px; color: #1e293b; }
        .header { background: var(--red); color: white; padding: 2rem 1rem 4rem; text-align: center; border-radius: 0 0 2.5rem 2.5rem; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        .container { max-width: 500px; margin: -3.5rem auto 0; padding: 0 15px; position: relative; z-index: 10; }
        .glass-card { background: white; padding: 1.5rem; border-radius: 1.5rem; margin-bottom: 1.2rem; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .modal { position: fixed; inset: 0; background: rgba(0,0,0,0.7); display: none; align-items: center; justify-content: center; z-index: 5000; padding: 20px; }
        .modal-content { background: white; width: 100%; max-width: 420px; border-radius: 2rem; padding: 2rem; max-height: 85vh; overflow-y: auto; }
        .stats-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 1rem; }
        .stat-card { background: white; padding: 1rem; border-radius: 1.2rem; text-align: center; border: 1px solid #e2e8f0; }
        .stat-card i { color: var(--blue); margin-bottom: 5px; font-size: 1.2rem; }
        .stat-card b { font-size: 1.4rem; display: block; }
        .chip-group { display: flex; gap: 8px; margin-top: 10px; }
        .chip { flex: 1; padding: 12px; border-radius: 10px; border: 2.2px solid #e2e8f0; text-align: center; font-weight: 800; cursor: pointer; }
        .active-1 { background: #dcfce7; color: #166534; border-color: #22c55e; }
        .active-0 { background: #fee2e2; color: #991b1b; border-color: #ef4444; }
        input, textarea, select { width: 100%; padding: 14px; margin: 8px 0; border-radius: 12px; border: 1px solid #cbd5e1; box-sizing: border-box; font-family: inherit; }
        .btn { width: 100%; padding: 16px; border: none; border-radius: 14px; font-weight: 800; cursor: pointer; text-transform: uppercase; transition: 0.2s; }
        .btn-red { background: var(--red); color: white; }
        .btn-blue { background: var(--blue); color: white; }
        .nav-bar { position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); width: 92%; max-width: 450px; background: #1e293b; display: flex; justify-content: space-around; padding: 15px; border-radius: 2.5rem; z-index: 1000; box-shadow: 0 15px 30px rgba(0,0,0,0.3); }
        .nav-item { color: #64748b; font-size: 1.6rem; cursor: pointer; }
        .nav-item.active { color: var(--yellow); transform: translateY(-5px); }
        .hidden { display: none !important; }
        #login-screen { position: fixed; inset: 0; background: linear-gradient(135deg, var(--red), var(--blue)); z-index: 9999; display: flex; align-items: center; justify-content: center; }
    </style>
</head>
<body>

<div id="modal-edit" class="modal">
    <div class="modal-content">
        <h3 style="margin-top:0">Editar Datos</h3>
        <input type="hidden" id="edit-id">
        <input id="edit-n" placeholder="Nombre">
        <input id="edit-w" placeholder="WhatsApp">
        <input id="edit-e" type="number" placeholder="Edad">
        <small>Nacimiento:</small>
        <input id="edit-f" type="date">
        <button class="btn btn-blue" onclick="app.updateJoven()">Guardar Cambios</button>
        <button class="btn" style="color:var(--red)" onclick="document.getElementById('modal-edit').style.display='none'">Cancelar</button>
    </div>
</div>

<div id="modal-bitacora" class="modal" onclick="if(event.target==this) this.style.display='none'">
    <div class="modal-content">
        <h3 id="m-fecha" style="color:var(--red); margin-top:0;"></h3>
        <p><strong>Decisiones:</strong></p>
        <div id="m-acta" style="background:#f1f5f9; padding:15px; border-radius:12px; font-size:0.9rem;"></div>
        <div style="display:flex; gap:10px; margin: 15px 0;">
            <div style="flex:1; background:#dcfce7; padding:10px; border-radius:10px; text-align:center;"><b id="m-si-cnt">0</b><br><small>SÍ</small></div>
            <div style="flex:1; background:#fee2e2; padding:10px; border-radius:10px; text-align:center;"><b id="m-no-cnt">0</b><br><small>NO</small></div>
        </div>
        <p style="color:green; font-size:0.8rem;"><strong>LLEGARON:</strong></p>
        <div id="m-si" style="font-size:0.85rem; white-space:pre-line;"></div>
        <p style="color:red; font-size:0.8rem; margin-top:10px;"><strong>FALTARON:</strong></p>
        <div id="m-no" style="font-size:0.85rem; white-space:pre-line;"></div>
        <button class="btn btn-red" style="margin-top:20px;" onclick="document.getElementById('modal-bitacora').style.display='none'">Cerrar</button>
    </div>
</div>

<div id="login-screen">
    <div class="glass-card" style="width: 300px; text-align: center;">
        <i class="fas fa-lock fa-3x" style="color:var(--red); margin-bottom: 10px;"></i>
        <h2>Don Bosco Login</h2>
        <input type="text" id="user" placeholder="Usuario">
        <input type="password" id="pass" placeholder="Contraseña">
        <button class="btn btn-red" onclick="app.login()">Entrar</button>
    </div>
</div>

<div id="main-app" class="hidden">
    <header class="header">
        <h1 style="margin:0; font-size: 1.6rem; font-weight: 800;">Don Bosco Connect</h1>
        <small id="txt-fecha"></small>
    </header>

    <div class="container">
        <div id="tab-home" class="tab-content">
            <div class="stats-row">
                <div class="stat-card"><i class="fas fa-users"></i><b id="dash-jov">0</b><small>Jóvenes</small></div>
                <div class="stat-card"><i class="fas fa-wallet"></i><b id="dash-sal">$0.00</b><small>Caja</small></div>
            </div>
            
            <div class="glass-card">
                <h3><i class="fas fa-calendar-star" style="color:var(--yellow)"></i> Próximos Eventos</h3>
                <div id="dash-eventos"></div>
            </div>

            <div class="glass-card">
                <h3><i class="fas fa-history"></i> Bitácora (Últimas 3)</h3>
                <div id="bit-list"></div>
            </div>

            <div class="glass-card">
                <h3><i class="fas fa-exchange-alt"></i> Últimos Movimientos</h3>
                <div id="fin-list"></div>
            </div>
        </div>

        <div id="tab-lista" class="tab-content hidden">
            <div class="glass-card">
                <h3><i class="fas fa-edit"></i> Pase de Lista</h3>
                <div id="cont-asistencia"></div>
                <textarea id="acta-dia" rows="3" placeholder="Acuerdos de hoy..."></textarea>
                <button class="btn btn-red" onclick="app.guardarTodo()">Guardar Sesión</button>
            </div>
        </div>

        <div id="tab-config" class="tab-content hidden">
            <div class="glass-card">
                <h3><i class="fas fa-money-bill-wave"></i> Dinero</h3>
                <select id="f-tipo"><option value="ingreso">🟢 Entrada</option><option value="egreso">🔴 Salida</option></select>
                <input type="number" id="f-monto" placeholder="0.00">
                <input type="text" id="f-det" placeholder="Concepto">
                <button class="btn btn-blue" onclick="app.addFinanza()">Anotar Movimiento</button>
            </div>
            <div class="glass-card">
                <h3><i class="fas fa-calendar-plus"></i> Crear Evento</h3>
                <input id="ev-t" placeholder="Título">
                <input id="ev-f" type="date">
                <textarea id="ev-d" rows="1" placeholder="Descripción..."></textarea>
                <button class="btn btn-blue" onclick="app.addEvento()">Agendar Evento</button>
            </div>
        </div>

        <div id="tab-grupo" class="tab-content hidden">
            <div class="glass-card">
                <h3><i class="fas fa-user-plus"></i> Nuevo Joven</h3>
                <input id="j-n" placeholder="Nombre">
                <input id="j-w" placeholder="WhatsApp">
                <input id="j-e" type="number" placeholder="Edad">
                <small>Nacimiento:</small>
                <input id="j-f" type="date">
                <button class="btn btn-blue" onclick="app.addJoven()">Registrar Miembro</button>
            </div>
            <div class="glass-card">
                <h3><i class="fas fa-users-cog"></i> Listado y Gestión</h3>
                <div id="full-list-admin"></div>
            </div>
        </div>
    </div>

    <nav class="nav-bar">
        <div class="nav-item active" onclick="app.switchTab('tab-home', this)"><i class="fas fa-home"></i></div>
        <div id="nav-lista" class="nav-item" onclick="app.switchTab('tab-lista', this)"><i class="fas fa-clipboard-list"></i></div>
        <div class="nav-item" onclick="app.switchTab('tab-config', this)"><i class="fas fa-tools"></i></div>
        <div class="nav-item" onclick="app.switchTab('tab-grupo', this)"><i class="fas fa-user-friends"></i></div>
        <div class="nav-item" onclick="app.logout()"><i class="fas fa-power-off"></i></div>
    </nav>
</div>

<script>
const app = {
    user: JSON.parse(localStorage.getItem('db_session')),
    asistencias: {},
    esMartes: false,

    async api(action, data = {}) {
        const res = await fetch(`?action=${action}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data)
        });
        return await res.json();
    },

    async login() {
        const u = document.getElementById('user').value;
        const p = document.getElementById('pass').value;
        if(!u || !p) return alert("Completa los campos");
        const res = await this.api('login', {usuario: u, password: p});
        if(res.success) { localStorage.setItem('db_session', JSON.stringify(res.user)); location.reload(); }
        else alert("Credenciales incorrectas");
    },

    logout() { localStorage.removeItem('db_session'); location.reload(); },

    init() {
        if(!this.user) return;
        document.getElementById('login-screen').classList.add('hidden');
        document.getElementById('main-app').classList.remove('hidden');
        document.getElementById('txt-fecha').innerText = new Date().toLocaleDateString('es-ES', {weekday:'long', day:'numeric', month:'long'});
        this.cargarDashboard();
        this.cargarDatosFull();
    },

    switchTab(id, el) {
        if(id === 'tab-lista' && !this.esMartes) { alert("Pase de lista solo disponible los MARTES."); return; }
        document.querySelectorAll('.tab-content').forEach(t => t.classList.add('hidden'));
        document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
        document.getElementById(id).classList.remove('hidden');
        el.classList.add('active');
    },

    async cargarDashboard() {
        try {
            const res = await this.api('get_dashboard');
            this.esMartes = res.es_martes;
            
            if(!this.esMartes) document.getElementById('nav-lista').style.opacity = '0.3';
            
            // Stats actualizados con IDs correctos
            document.getElementById('dash-sal').innerText = '$' + (res.saldo || 0).toFixed(2);
            document.getElementById('dash-jov').innerText = res.jovenes_total || 0;
            
            // Render Bitácora (Limitada a 3)
            document.getElementById('bit-list').innerHTML = res.bitacora.map(b => `
                <div onclick="app.verModal('${b.fecha}', '${b.acta_decisiones.replace(/'/g, "\\'")}', \`${b.lista_si}\`, \`${b.lista_no}\`, ${b.si_cnt}, ${b.no_cnt})" 
                     style="padding:15px 0; border-bottom:1px solid #eee; cursor:pointer;">
                    <small style="color:var(--red); font-weight:800;">REUNIÓN ${b.fecha}</small><br>
                    <strong>${b.acta_decisiones.substring(0, 45)}...</strong>
                </div>
            `).join('') || "Sin registros.";

            // Render Finanzas (NUEVA SECCIÓN EN HOME)
            document.getElementById('fin-list').innerHTML = res.finanzas.map(f => `
                <div style="display:flex; justify-content:space-between; padding:10px 0; border-bottom:1px solid #f1f5f9; font-size:0.85rem;">
                    <span>${f.detalle}</span>
                    <b style="color:${f.tipo === 'ingreso' ? '#166534' : '#991b1b'}">
                        ${f.tipo === 'ingreso' ? '+' : '-'}$${parseFloat(f.monto).toFixed(2)}
                    </b>
                </div>
            `).join('') || "No hay movimientos.";

        } catch(e) { console.error("Error dash:", e); }
    },

    verModal(f, a, si, no, scnt, ncnt) {
        document.getElementById('m-fecha').innerText = f;
        document.getElementById('m-acta').innerText = a;
        document.getElementById('m-si-cnt').innerText = scnt;
        document.getElementById('m-no-cnt').innerText = ncnt;
        document.getElementById('m-si').innerText = si;
        document.getElementById('m-no').innerText = no;
        document.getElementById('modal-bitacora').style.display = 'flex';
    },

    async cargarDatosFull() {
        const data = await this.api('get_data_full');
        document.getElementById('cont-asistencia').innerHTML = data.jovenes.map(j => `
            <div style="margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:8px;">
                <strong>${j.nombre}</strong>
                <div class="chip-group">
                    <div class="chip" id="si-${j.id_joven}" onclick="app.marcar(${j.id_joven}, 1)">SÍ</div>
                    <div class="chip" id="no-${j.id_joven}" onclick="app.marcar(${j.id_joven}, 0)">NO</div>
                </div>
                <input type="text" id="mot-${j.id_joven}" class="hidden" placeholder="¿Por qué faltó?">
            </div>
        `).join('');

        document.getElementById('full-list-admin').innerHTML = data.jovenes.map(j => `
            <div style="display:flex; justify-content:space-between; align-items:center; padding:10px 0; border-bottom:1px solid #f1f5f9;">
                <span style="font-size:0.9rem">${j.nombre}</span>
                <div>
                    <button class="btn btn-blue" style="padding:5px 10px; width:auto; font-size:0.7rem;" onclick="app.abrirEditar(${j.id_joven}, '${j.nombre}', '${j.whatsapp}', ${j.edad}, '${j.fecha_nacimiento}')">EDITAR</button>
                    <button class="btn btn-red" style="padding:5px 10px; width:auto; font-size:0.7rem;" onclick="app.borrarJoven(${j.id_joven})">X</button>
                </div>
            </div>
        `).join('');

        document.getElementById('dash-eventos').innerHTML = data.eventos.map(e => `
            <div style="background:#fffcf0; padding:10px; border-left:4px solid var(--yellow); border-radius:10px; margin-bottom:8px; font-size:0.9rem;">
                <b>${e.fecha_evento}</b>: ${e.titulo}
            </div>
        `).join('') || "No hay eventos próximos.";
    },

    marcar(id, val) {
        this.asistencias[id] = val;
        document.getElementById(`si-${id}`).className = 'chip ' + (val===1?'active-1':'');
        document.getElementById(`no-${id}`).className = 'chip ' + (val===0?'active-0':'');
        document.getElementById(`mot-${id}`).classList.toggle('hidden', val===1);
    },

    async guardarTodo() {
        const acta = document.getElementById('acta-dia').value;
        if(!acta) return alert("Ingresa acuerdos.");
        const payload = {};
        for(let id in this.asistencias) {
            payload[id] = { asistio: this.asistencias[id], motivo: document.getElementById(`mot-${id}`).value };
        }
        if(Object.keys(payload).length === 0) return alert("Marca la asistencia.");
        const res = await this.api('save_full_asistencia', {acta, asistencias: payload, user_id: this.user.id});
        if(res.success) { alert("¡Guardado!"); location.reload(); }
    },

    async addJoven() {
        const n = document.getElementById('j-n').value;
        const w = document.getElementById('j-w').value;
        const e = document.getElementById('j-e').value;
        const f = document.getElementById('j-f').value;
        if(!n) return alert("Nombre requerido");
        await this.api('add_joven', {nombre: n, whatsapp: w, edad: e, nac: f});
        location.reload();
    },

    abrirEditar(id, n, w, e, f) {
        document.getElementById('edit-id').value = id;
        document.getElementById('edit-n').value = n;
        document.getElementById('edit-w').value = w;
        document.getElementById('edit-e').value = e;
        document.getElementById('edit-f').value = f;
        document.getElementById('modal-edit').style.display = 'flex';
    },

    async updateJoven() {
        const data = {
            id: document.getElementById('edit-id').value,
            nombre: document.getElementById('edit-n').value,
            whatsapp: document.getElementById('edit-w').value,
            edad: document.getElementById('edit-e').value,
            nac: document.getElementById('edit-f').value
        };
        const res = await this.api('edit_joven', data);
        if(res.success) location.reload();
    },

    async borrarJoven(id) {
        if(confirm("¿Dar de baja?")) { await this.api('delete_joven', {id}); location.reload(); }
    },

    async addFinanza() {
        const t = document.getElementById('f-tipo').value;
        const m = document.getElementById('f-monto').value;
        const d = document.getElementById('f-det').value;
        if(!m || !d) return alert("Faltan datos financieros");
        await this.api('add_finanza', {tipo: t, monto: m, detalle: d});
        location.reload();
    },

    async addEvento() {
        const t = document.getElementById('ev-t').value;
        const f = document.getElementById('ev-f').value;
        const d = document.getElementById('ev-d').value;
        if(!t || !f) return alert("Faltan datos del evento");
        await this.api('add_evento', {titulo: t, fecha: f, desc: d});
        location.reload();
    }
};

window.onload = () => app.init();
</script>
</body>
</html>