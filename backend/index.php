<?php
declare(strict_types=1);

set_exception_handler(static function (Throwable $error): void {
    error_log('Camins API: '.$error->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['error' => 'Error interno al procesar la solicitud.']);
});

// API REST pequeña para el frontend Angular. Requiere PHP 8+, PDO MySQL y Apache.
date_default_timezone_set('America/La_Paz');
$configFile = __DIR__ . '/config/config.php';
if (!is_file($configFile)) { http_response_code(500); header('Content-Type: application/json'); echo json_encode(['error' => 'Falta configurar backend/config/config.php.']); exit; }
$config = require $configFile;
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && hash_equals((string)$config['allowed_origin'], $origin)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

session_name('camins_session');
session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Lax', 'path' => '/']);
session_start();
try {
    $pdo = new PDO("mysql:host={$config['db_host']};dbname={$config['db_name']};charset=utf8mb4", $config['db_user'], $config['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
} catch (Throwable $e) { fail(503, 'No se pudo conectar con MySQL. Revisa config/config.php y que MySQL esté iniciado.'); }

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
if ($scriptDirectory !== '/' && str_starts_with($path, $scriptDirectory)) $path = substr($path, strlen($scriptDirectory));
$path = '/' . trim($path, '/');
$body = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($body)) $body = [];

if ($path === '/api/health' && $method === 'GET') respond(['ok' => true, 'database' => 'connected', 'zip' => class_exists('ZipArchive')]);
if ($path === '/api/logout' && $method === 'POST') { $_SESSION = []; session_destroy(); respond(['ok' => true]); }
if ($path === '/api/profiles' && $method === 'GET') {
    $rows=$pdo->query("SELECT id,username,name,role,area,department FROM usuarios WHERE active=1 AND role NOT IN ('recepcion','contabilidad') ORDER BY name")->fetchAll();
    foreach($rows as &$row){$row['role']=normalize_role((string)$row['role']);$row['area']=role_area($row['role']);}
    respond(['users'=>$rows]);
}
if ($path === '/api/select-profile' && $method === 'POST') {
    $stmt=$pdo->prepare('SELECT id,username,name,role,area,department FROM usuarios WHERE username=? AND active=1'); $stmt->execute([trim((string)($body['username']??''))]); $profile=$stmt->fetch();
    if(!$profile) fail(404,'Ese perfil no está activo.'); $profile['role']=normalize_role((string)$profile['role']); if(in_array($profile['role'],['recepcion','contabilidad'],true)) fail(403,'El recorrido habilitado del sistema llega hasta Contrataciones.'); session_regenerate_id(true); $_SESSION['user_id']=(int)$profile['id']; $profile['area']=role_area($profile['role']); respond(['user'=>$profile]);
}
$user = current_user($pdo);
// Libera el bloqueo de sesión PHP; permite que Angular consulte solicitudes y notificaciones en paralelo.
session_write_close();
if ($path === '/api/me' && $method === 'GET') respond(['user' => $user]);
if ($path === '/api/requests' && $method === 'GET') {
    $sql = 'SELECT r.*,u.username AS requester,u.name AS requester_name FROM solicitudes r JOIN usuarios u ON u.id=r.requester_id';
    $sql .= ' ORDER BY r.created_at DESC';
    $requests = $pdo->query($sql)->fetchAll();
    $requests = hydrate_requests($pdo, $requests);
    respond(['requests' => $requests]);
}
if ($path === '/api/requests' && $method === 'POST') {
    if (!in_array($user['role'], ['solicitante','superadmin'], true)) fail(403, 'Tu perfil no puede crear expedientes.');
    $subject = trim((string)($body['subject'] ?? '')); $description = trim((string)($body['description'] ?? '')); $area = trim((string)($user['department'] ?? 'Unidad Solicitante'));
    $modality = (string)($body['modality'] ?? '');
    if ($subject === '' || strlen($subject) > 255 || $area === '' || !in_array($modality, ['D.S. 4505','D.S. 0181'], true)) fail(422, 'Completa objeto, área y modalidad válidos.');
    $pdo->beginTransaction();
    try {
        $temporaryCode='TMP-'.bin2hex(random_bytes(10));
        $stmt = $pdo->prepare('INSERT INTO solicitudes (code,subject,description,modality,requester_id,requester_area) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$temporaryCode,$subject,$description,$modality,$user['id'],$area]); $id=(int)$pdo->lastInsertId();
        $code='CC-' . date('Y') . '-' . str_pad((string)$id,4,'0',STR_PAD_LEFT);
        $pdo->prepare('UPDATE solicitudes SET code=? WHERE id=?')->execute([$code,$id]);
        $pdo->prepare("INSERT INTO notas_solicitud (request_id,author_id,kind,message) VALUES (?,?,'sistema',?)")->execute([$id,$user['id'],'Expediente creado.']);
        $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,0,0,'creado',?)")->execute([$id,$user['id'],$code]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    respond(['request' => find_request($pdo,$id)], 201);
}

if (preg_match('#^/api/requests/(\d+)(?:/(advance|observe|resubmit|documents))?$#', $path, $m)) {
    $requestId=(int)$m[1]; $action=$m[2] ?? '';
    $request=find_request($pdo,$requestId); if (!$request) fail(404,'Expediente no encontrado.');
    assert_can_view($pdo,$user,$request);
    if ($method==='GET' && $action==='') respond(['request'=>$request]);
    if ($method==='POST' && $action==='observe') {
        if($request['status']==='Completado') fail(409,'No se puede observar un expediente completado.'); if($request['status']==='Observado') fail(409,'Este expediente ya está devuelto a la Unidad Solicitante.'); $canReview=($user['role']==='superadmin'&&$user['area']==='global')||(!in_array($user['role'],['solicitante','recepcion','contabilidad'],true)&&$user['area']===role_area($user['role'])); if(!$canReview) fail(403,'Solo un perfil de revisión activo puede enviar observaciones.');
        $message=trim((string)($body['message'] ?? '')); if ($message==='') fail(422,'Escribe el motivo de la observación.');
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE solicitudes SET status='Observado',current_step=0 WHERE id=?")->execute([$requestId]);
        add_note($pdo,$requestId,$user['id'],'observacion',$message);
        $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,?,0,'observado',?)")->execute([$requestId,$user['id'],$request['current_step'],$message]);
        notify_user($pdo,(int)$request['requester_id'],$requestId,'Tienes una observación en '.$request['code'],'Hola, '.$user['name'].' te dejó una observación en el expediente '.$request['code'].' · '.$request['subject'].': '.$message);
        $pdo->commit(); respond(['request'=>find_request($pdo,$requestId)]);
    }
    if ($method==='POST' && $action==='resubmit') {
        if ($user['role']!=='solicitante' || (int)$user['id']!==(int)$request['requester_id'] || $request['status']!=='Observado') fail(403,'Solo la Unidad Solicitante puede reenviar un expediente observado.');
        $lastObservation=$pdo->prepare("SELECT h.from_step,h.actor_id,u.area AS observer_area FROM historial_flujo h JOIN usuarios u ON u.id=h.actor_id WHERE h.request_id=? AND h.action='observado' ORDER BY h.id DESC LIMIT 1");
        $lastObservation->execute([$requestId]); $observation=$lastObservation->fetch(PDO::FETCH_ASSOC) ?: [];
        $steps=steps_for($request['modality']); $observerStep=stage_index((string)($observation['observer_area']??''),$request['modality']);
        $returnStep=$observerStep>=1?$observerStep:(int)($observation['from_step']??0);
        if($returnStep<=0 || $returnStep>=count($steps)) $returnStep=1;
        $reviewerRole=role_for_area($steps[$returnStep]['id']); $recipients=[];
        if($reviewerRole!==null && !empty($observation['actor_id'])){
            $reviewer=$pdo->prepare('SELECT id FROM usuarios WHERE id=? AND role=? AND active=1 LIMIT 1');
            $reviewer->execute([(int)$observation['actor_id'],$reviewerRole]); $reviewerId=$reviewer->fetchColumn();
            if($reviewerId!==false) $recipients=[(int)$reviewerId];
        }
        if(!$recipients) $recipients=area_user_ids($pdo,$steps[$returnStep]['id']);
        if(!$recipients) fail(409,'No hay un revisor activo en el área que observó el expediente.');
        $pdo->beginTransaction(); $savedPaths=[];
        try {
            $uploads=[]; $replacementFiles=$_FILES['replacement_files']??null;
            if(is_array($replacementFiles['name']??null)){
                foreach($replacementFiles['name'] as $key=>$name){
                    $error=(int)($replacementFiles['error'][$key]??UPLOAD_ERR_NO_FILE); if($error===UPLOAD_ERR_NO_FILE) continue;
                    $documentId=(int)$key;
                    $oldQuery=$pdo->prepare('SELECT id,uploaded_by,original_name FROM documentos WHERE id=? AND request_id=? AND deleted_at IS NULL FOR UPDATE');
                    $oldQuery->execute([$documentId,$requestId]); $oldDocument=$oldQuery->fetch(PDO::FETCH_ASSOC);
                    if(!$oldDocument || (int)$oldDocument['uploaded_by']!==(int)$user['id']) fail(403,'Solo puedes reemplazar documentos que tú adjuntaste.');
                    $uploads[]=['replaceId'=>$documentId,'oldName'=>$oldDocument['original_name'],'name'=>$name,'tmp'=>$replacementFiles['tmp_name'][$key]??'','size'=>(int)($replacementFiles['size'][$key]??0),'error'=>$error];
                }
            }
            $additionalFiles=$_FILES['additional_files']??null;
            if(is_array($additionalFiles['name']??null)){
                foreach($additionalFiles['name'] as $key=>$name){
                    $error=(int)($additionalFiles['error'][$key]??UPLOAD_ERR_NO_FILE); if($error===UPLOAD_ERR_NO_FILE) continue;
                    $uploads[]=['replaceId'=>null,'oldName'=>null,'name'=>$name,'tmp'=>$additionalFiles['tmp_name'][$key]??'','size'=>(int)($additionalFiles['size'][$key]??0),'error'=>$error];
                }
            }
            if(!$uploads) fail(422,'Selecciona un archivo corregido o adjunta el documento que falta antes de reenviar.');
            $allowed=['application/pdf','image/jpeg','image/png'];
            foreach($uploads as &$upload){
                if($upload['error']!==UPLOAD_ERR_OK || $upload['size']<1 || $upload['size']>(int)$config['max_upload_bytes']) fail(422,'Archivo inválido, demasiado grande o con error de subida. Límite 15 MB por archivo.');
                $extension=strtolower(pathinfo((string)$upload['name'],PATHINFO_EXTENSION));
                $mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$upload['tmp']) ?: 'application/octet-stream';
                if(in_array($extension,['doc','docx','xls','xlsx'],true)){ $officeMime=office_document_mime((string)$upload['tmp'],$extension); if($officeMime===null) fail(422,'El archivo Word o Excel no es válido. Vuelve a guardarlo e inténtalo otra vez.'); $mime=$officeMime; }
                elseif(!in_array($mime,$allowed,true)) fail(422,'Tipo de archivo no permitido. Usa PDF, JPG, PNG, Word o Excel.');
                $upload['mime']=$mime;
            }
            unset($upload);
            $insert=$pdo->prepare('INSERT INTO documentos (request_id,uploaded_by,original_name,stored_name,mime_type,file_size) VALUES (?,?,?,?,?,?)');
            foreach($uploads as $upload){
                $stored=bin2hex(random_bytes(24)); $destination=rtrim($config['upload_dir'],'/\\').DIRECTORY_SEPARATOR.$stored;
                if(!move_uploaded_file((string)$upload['tmp'],$destination)) throw new RuntimeException('No se pudo guardar uno de los documentos corregidos.');
                $savedPaths[]=$destination; $newName=basename((string)$upload['name']);
                $insert->execute([$requestId,$user['id'],$newName,$stored,$upload['mime'],$upload['size']]);
                if($upload['replaceId']!==null){
                    $pdo->prepare('UPDATE documentos SET deleted_at=CURRENT_TIMESTAMP WHERE id=? AND request_id=? AND deleted_at IS NULL')->execute([$upload['replaceId'],$requestId]);
                    $detail='Reemplazó '.$upload['oldName'].' por '.$newName.'.';
                } else $detail='Adjuntó '.$newName.' como documento de corrección.';
                add_note($pdo,$requestId,$user['id'],'movimiento',$user['name'].' '.$detail);
                $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,0,0,'documento',?)")->execute([$requestId,$user['id'],$detail]);
            }
            $pdo->prepare("UPDATE solicitudes SET status='En curso',current_step=? WHERE id=?")->execute([$returnStep,$requestId]);
            add_note($pdo,$requestId,$user['id'],'movimiento',$user['name'].' corrigió y reenvió el expediente a '.$steps[$returnStep]['title'].'.');
            $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,0,?,'reenviado',?)")->execute([$requestId,$user['id'],$returnStep,'Documentos corregidos y enviados a '.$steps[$returnStep]['title'].'.']);
            foreach($recipients as $recipient) notify_user($pdo,$recipient,$requestId,'Expediente corregido y reenviado','La Unidad Solicitante corrigió el expediente '.$request['code'].' · '.$request['subject'].' y lo devolvió a tu bandeja de '.$steps[$returnStep]['title'].'.');
            $pdo->commit();
        } catch(Throwable $error) {
            if($pdo->inTransaction()) $pdo->rollBack();
            foreach($savedPaths as $savedPath) if(is_file($savedPath)) @unlink($savedPath);
            throw $error;
        }
        respond(['request'=>find_request($pdo,$requestId)]);
    }
    if ($method==='POST' && $action==='advance') {
        assert_can_edit($user,$request); $steps=steps_for($request['modality']); $next=(int)$request['current_step']+1; $complete=$next>=count($steps); $recipients=$complete?[]:area_user_ids($pdo,$steps[$next]['id']);
        if(!$complete&&!$recipients) fail(409,'No hay usuarios activos asignados a '.$steps[$next]['title'].'. Pide al superadministrador que cree o active una cuenta para esa área.');
        $requiredUploads=required_advance_uploads($request);
        if($requiredUploads>0){
            if((int)$request['current_step']===0){$count=$pdo->prepare('SELECT COUNT(*) FROM documentos WHERE request_id=? AND deleted_at IS NULL');$count->execute([$requestId]);$uploaded=(int)$count->fetchColumn();}
            else $uploaded=documents_uploaded_this_stage($pdo,$request,$user);
            if($uploaded<$requiredUploads){
                if((int)$request['current_step']===0) $reason=$request['modality']==='D.S. 4505'?'Adjunta los 5 documentos obligatorios de inicio (nota, requerimiento, especificaciones, reporte SICOES y respaldo de precio).':'Adjunta los 4 formularios obligatorios de inicio (nota, justificación, requerimiento y especificaciones).';
                elseif((int)$request['current_step']===3) $reason='Presupuesto debe adjuntar el Formulario de Requerimiento certificado y el Certificado Presupuestario.';
                elseif((int)$request['current_step']===4) $reason=$requiredUploads===2?'Planificación debe adjuntar la validación POA y el Formulario PAC 01 porque el monto supera Bs. 20.000.':'Planificación debe adjuntar la validación POA antes de derivar.';
                else $reason=$request['modality']==='D.S. 4505'?'Contrataciones debe adjuntar la orden formalizada del Catálogo Electrónico antes de cerrar.':'Contrataciones debe adjuntar la Declaración Jurada y el Contrato u Orden de Compra antes de cerrar.';
                fail(409,$reason);
            }
        }
        if ((int)$request['current_step']===1 && $user['role']!=='jefe-medico') fail(403,'Solo Jefatura Médica puede aprobar y derivar esta etapa.');
        if ($user['role']==='jefe-medico' && (int)$request['current_step']===1) { $count=$pdo->prepare('SELECT COUNT(*) FROM documentos WHERE request_id=? AND deleted_at IS NULL'); $count->execute([$requestId]); if((int)$count->fetchColumn()<1) fail(409,'Adjunta y revisa el formulario de solicitud antes de aprobar.'); }
        $pdo->beginTransaction();
        if ($user['role']==='jefe-medico' && (int)$request['current_step']===1) { $approvalCode='CAM-JM-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3))); $pdo->prepare('INSERT INTO aprobaciones_solicitud (request_id,approver_id,approval_code,note) VALUES (?,?,?,?)')->execute([$requestId,$user['id'],$approvalCode,trim((string)($body['approvalNote']??''))?:null]); add_note($pdo,$requestId,$user['id'],'movimiento',$user['name'].' aprobó la solicitud en Jefatura Médica. Sello '.$approvalCode.'.'); create_approval_seal_word($pdo,$config,$request,$user,$approvalCode); }
        if (in_array((int)$request['current_step'],[3,4],true)) { $stage=$steps[(int)$request['current_step']]['id']; $stageTitle=$stage==='presupuesto'?'Presupuesto':'Planificación'; $approverTitle=$stage==='presupuesto'?'Analista de Presupuestos':'Responsable de Planificación'; $approvedAt=(new DateTimeImmutable('now',new DateTimeZone('America/La_Paz')))->format('Y-m-d H:i:s'); $approvalCode='CAM-'.strtoupper($stage).'-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(4))); $pdo->prepare('INSERT INTO aprobaciones_etapa (request_id,stage,approver_id,approver_title,approval_code,approved_at) VALUES (?,?,?,?,?,?)')->execute([$requestId,$stage,$user['id'],$approverTitle,$approvalCode,$approvedAt]); add_note($pdo,$requestId,$user['id'],'movimiento',$user['name'].' aprobó la etapa de '.$stageTitle.' como '.$approverTitle.'. Sello '.$approvalCode.'.'); create_stage_approval_word($pdo,$config,$request,$user,$stage,$approverTitle,$approvedAt,$approvalCode); }
        if ($complete) { $pdo->prepare("UPDATE solicitudes SET status='Completado' WHERE id=?")->execute([$requestId]); create_request_folder($pdo,$config,$request); add_note($pdo,$requestId,$user['id'],'movimiento',$user['name'].' cerró y archivó el expediente.'); $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action) VALUES (?,?,?,?,'completado')")->execute([$requestId,$user['id'],$request['current_step'],$request['current_step']]); notify_user($pdo,(int)$request['requester_id'],$requestId,'Expediente '.$request['code'].' cerrado','Hola, '.$user['name'].' cerró el expediente '.$request['code'].' · '.$request['subject'].'. La carpeta quedó archivada.'); }
        else { $pdo->prepare("UPDATE solicitudes SET current_step=?,status='En curso' WHERE id=?")->execute([$next,$requestId]); add_note($pdo,$requestId,$user['id'],'movimiento',$user['name'].' derivó el expediente a '.$steps[$next]['title'].'.'); $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,?,?,'derivado',?)")->execute([$requestId,$user['id'],$request['current_step'],$next,isset($approvalCode)?'Sello de aprobación '.$approvalCode:null]); if(in_array($steps[$next]['id'],['presupuesto','planificacion'],true)) create_stage_word($pdo,$config,$request,$user,$steps[$next]['id']); foreach($recipients as $recipient) notify_user($pdo,$recipient,$requestId,'Nuevo expediente en tu bandeja','Hola, '.$user['name'].' te envió el expediente '.$request['code'].' · '.$request['subject'].' a tu bandeja de '.$steps[$next]['title'].'.'); }
        $pdo->commit(); respond(['request'=>find_request($pdo,$requestId)]);
    }
    if ($method==='POST' && $action==='documents') {
        assert_can_edit($user,$request);
        if (!isset($_FILES['files'])) fail(422,'Adjunta al menos un archivo usando el campo files.');
        $files=$_FILES['files']; $names=is_array($files['name'])?$files['name']:[$files['name']]; $tmp=is_array($files['tmp_name'])?$files['tmp_name']:[$files['tmp_name']]; $sizes=is_array($files['size'])?$files['size']:[$files['size']]; $errors=is_array($files['error'])?$files['error']:[$files['error']];
        $saved=[]; $allowed=['application/pdf','image/jpeg','image/png'];
        foreach ($names as $i=>$name) {
            if ($errors[$i]!==UPLOAD_ERR_OK || $sizes[$i]>(int)$config['max_upload_bytes']) fail(422,'Archivo inválido, demasiado grande o con error de subida. Límite 15 MB por archivo.');
            $extension=strtolower(pathinfo((string)$name,PATHINFO_EXTENSION)); $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp[$i]) ?: 'application/octet-stream';
            if(in_array($extension,['doc','docx','xls','xlsx'],true)) { $officeMime=office_document_mime($tmp[$i],$extension); if($officeMime===null) fail(422,'El archivo Word o Excel no es válido. Vuelve a guardarlo como .docx o .xlsx e inténtalo otra vez.'); $mime=$officeMime; }
            elseif(!in_array($mime,$allowed,true)) fail(422,'Tipo de archivo no permitido. Usa PDF, JPG, PNG, Word o Excel.');
            $stored=bin2hex(random_bytes(24)); if (!move_uploaded_file($tmp[$i],rtrim($config['upload_dir'],'/\\').DIRECTORY_SEPARATOR.$stored)) fail(500,'No se pudo guardar el archivo en backend/uploads.');
            $pdo->prepare('INSERT INTO documentos (request_id,uploaded_by,original_name,stored_name,mime_type,file_size) VALUES (?,?,?,?,?,?)')->execute([$requestId,$user['id'],basename((string)$name),$stored,$mime,$sizes[$i]]); $saved[]=$stored;
        }
        add_note($pdo,$requestId,$user['id'],'movimiento',$user['name'].' adjuntó '.count($saved).' documento(s).');
        $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,?,?,'documento',?)")->execute([$requestId,$user['id'],$request['current_step'],$request['current_step'],count($saved).' archivo(s) adjunto(s)']);
        respond(['request'=>find_request($pdo,$requestId)]);
    }
}
if (preg_match('#^/api/documents/(\d+)/(download|preview)$#',$path,$m) && $method==='GET') {
    $stmt=$pdo->prepare('SELECT d.*,r.id AS rid,r.requester_id,r.current_step,r.status,r.modality FROM documentos d JOIN solicitudes r ON r.id=d.request_id WHERE d.id=? AND d.deleted_at IS NULL'); $stmt->execute([(int)$m[1]]); $doc=$stmt->fetch();
    if (!$doc) fail(404,'Documento no encontrado.'); assert_can_view($pdo,$user,$doc);
    $preview=$m[2]==='preview'; if(!$preview && $user['role']!=='solicitante' && $user['role']!=='superadmin' && $doc['status']!=='Completado') fail(403,'Las áreas revisoras pueden consultar los documentos en vista previa; la descarga estará disponible al cerrar el expediente.');
    $file=rtrim($config['upload_dir'],'/\\').DIRECTORY_SEPARATOR.$doc['stored_name']; if (!is_file($file)) fail(404,'El archivo no está disponible en el servidor.');
    if($preview&&!in_array($doc['mime_type'],['application/pdf','image/jpeg','image/png','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/msword','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/vnd.ms-excel'],true)) fail(415,'Este tipo de archivo no se puede previsualizar.');
    header_remove('Content-Type'); header('Content-Type: '.$doc['mime_type']); header('Content-Length: '.filesize($file)); header('Content-Disposition: '.($preview?'inline':'attachment').'; filename="'.rawurlencode($doc['original_name']).'"'); readfile($file); exit;
}
if (preg_match('#^/api/requests/(\d+)/archive$#',$path,$m) && $method==='GET') {
    $request=find_request($pdo,(int)$m[1]); if(!$request) fail(404,'Expediente no encontrado.'); assert_can_view($pdo,$user,$request); if($request['status']!=='Completado') fail(409,'La carpeta completa estará disponible cuando el expediente se cierre.'); if(!class_exists('ZipArchive')) fail(503,'El servidor PHP necesita habilitar la extensión ZipArchive para descargar la carpeta.');
    $stmt=$pdo->prepare('SELECT original_name,stored_name FROM documentos WHERE request_id=? AND deleted_at IS NULL ORDER BY id'); $stmt->execute([(int)$m[1]]); $archivePath=tempnam(sys_get_temp_dir(),'camins_'); $zip=new ZipArchive(); if($zip->open($archivePath,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) fail(500,'No se pudo preparar la carpeta del expediente.'); foreach($stmt->fetchAll() as $doc){$file=rtrim($config['upload_dir'],'/\\').DIRECTORY_SEPARATOR.$doc['stored_name']; if(is_file($file)) $zip->addFile($file,basename($doc['original_name']));} $zip->close(); header_remove('Content-Type'); header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="'.rawurlencode($request['code']).'_expediente.zip"'); header('Content-Length: '.filesize($archivePath)); readfile($archivePath); unlink($archivePath); exit;
}
if (preg_match('#^/api/documents/(\d+)/validate$#',$path,$m) && $method==='POST') {
    $stmt=$pdo->prepare('SELECT d.id AS document_id,d.original_name,r.id AS request_id,r.code,r.requester_id,r.current_step,r.status,r.modality FROM documentos d JOIN solicitudes r ON r.id=d.request_id WHERE d.id=? AND d.deleted_at IS NULL'); $stmt->execute([(int)$m[1]]); $doc=$stmt->fetch();
    if (!$doc) fail(404,'Documento no encontrado.'); if($user['role']==='solicitante') fail(403,'La Unidad Solicitante no puede sellar documentos. La validación corresponde al área revisora.'); assert_can_view($pdo,$user,$doc); assert_can_edit($user,$doc);
    $code='CAM-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(4))); $note=trim((string)($body['note']??''));
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO validaciones_documento (document_id,validator_id,validation_code,note) VALUES (?,?,?,?)')->execute([$doc['document_id'],$user['id'],$code,$note?:null]);
    add_note($pdo,(int)$doc['request_id'],$user['id'],'movimiento',$user['name'].' validó el documento '.$doc['original_name'].' en el sistema. Código '.$code.'.');
    $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,?,?,'validacion',?)")->execute([$doc['request_id'],$user['id'],$doc['current_step'],$doc['current_step'],$code.' · '.$doc['original_name']]);
    $pdo->commit(); respond(['validation'=>['code'=>$code,'validatedAt'=>date('Y-m-d H:i:s'),'validatedBy'=>$user['name'],'note'=>$note]]);
}
if ($path==='/api/notifications' && $method==='GET') { $stmt=$pdo->prepare('SELECT n.*,r.code AS request_code FROM notificaciones n JOIN solicitudes r ON r.id=n.request_id WHERE n.recipient_id=? ORDER BY n.created_at DESC'); $stmt->execute([$user['id']]); respond(['notifications'=>$stmt->fetchAll()]); }
if (preg_match('#^/api/notifications/(\d+)/read$#',$path,$m) && $method==='PATCH') { $stmt=$pdo->prepare('UPDATE notificaciones SET is_read=1 WHERE id=? AND recipient_id=?'); $stmt->execute([(int)$m[1],$user['id']]); respond(['ok'=>true]); }
if ($path==='/api/users' && $method==='GET') { require_admin($user); $stmt=$pdo->query("SELECT id,username,name,role,area,department,active,created_at FROM usuarios WHERE role NOT IN ('recepcion','contabilidad') ORDER BY name"); respond(['users'=>$stmt->fetchAll()]); }
if ($path==='/api/users' && $method==='POST') {
    require_admin($user); $username=trim((string)($body['username']??'')); $name=trim((string)($body['name']??'')); $role=(string)($body['role']??''); $area=trim((string)($body['area']??'')); $department=trim((string)($body['department']??'Unidad Solicitante')); $password=(string)($body['password']??bin2hex(random_bytes(24)));
    $roles=['solicitante','jefe-medico','adm-financiero','presupuesto','planificacion','contrataciones','superadmin'];
    if (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/',$username)||$name===''||$area===''||$department===''||strlen($department)>120||!in_array($role,$roles,true)||strlen($password)<10) fail(422,'Revisa usuario, nombre, departamento, rol y contraseña (mínimo 10 caracteres).');
    if ($area !== role_area($role)) fail(422,'El área asignada debe corresponder con el rol seleccionado.');
    try { $stmt=$pdo->prepare('INSERT INTO usuarios (username,name,password_hash,role,area,department) VALUES (?,?,?,?,?,?)'); $stmt->execute([$username,$name,password_hash($password,PASSWORD_DEFAULT),$role,$area,$department]); }
    catch (PDOException $e) { if ($e->getCode()==='23000') fail(409,'Ese usuario ya existe.'); throw $e; }
    respond(['id'=>(int)$pdo->lastInsertId(),'username'=>$username],201);
}
if (preg_match('#^/api/users/(\d+)$#',$path,$m) && $method==='PATCH') { require_admin($user); $target=(int)$m[1]; if(array_key_exists('department',$body)){ $department=trim((string)$body['department']); if($department===''||strlen($department)>120) fail(422,'Escribe un área o unidad válida (máximo 120 caracteres).'); $pdo->prepare('UPDATE usuarios SET department=? WHERE id=?')->execute([$department,$target]); } if(array_key_exists('active',$body)){ $enabled=(bool)$body['active']; if($target===(int)$user['id']&&!$enabled) fail(409,'No puedes desactivar tu propia cuenta.'); $pdo->prepare('UPDATE usuarios SET active=? WHERE id=?')->execute([$enabled?1:0,$target]); } respond(['ok'=>true]); }
fail(404,'Ruta de API no encontrada.');

function office_document_mime(string $path,string $extension): ?string {
    if(in_array($extension,['docx','xlsx'],true)) {
        if(!class_exists('ZipArchive')) return null;
        $archive=new ZipArchive(); if($archive->open($path)!==true) return null;
        $entry=$extension==='docx'?'word/document.xml':'xl/workbook.xml'; $valid=$archive->locateName($entry)!==false; $archive->close();
        if($valid) return $extension==='docx'?'application/vnd.openxmlformats-officedocument.wordprocessingml.document':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        return null;
    }
    $signature=file_get_contents($path,false,null,0,8);
    if($signature==="\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") return $extension==='doc'?'application/msword':($extension==='xls'?'application/vnd.ms-excel':null);
    return null;
}
function create_approval_seal_word(PDO $pdo,array $config,array $request,array $user,string $approvalCode): void {
    if(!class_exists('ZipArchive')) throw new RuntimeException('El servidor PHP necesita habilitar ZipArchive para generar el sello descargable.');
    $lines=['CAJA DE SALUD DE CAMINOS','CONSTANCIA DE APROBACIÓN · JEFATURA MÉDICA','Expediente: '.$request['code'],'Objeto: '.$request['subject'],'Unidad solicitante: '.$request['requester_area'],'Aprobado por: '.$user['name'],'Fecha: '.date('d/m/Y H:i'),'SELLO ELECTRÓNICO: '.$approvalCode];
    $body=''; foreach($lines as $line){$body.='<w:p><w:r><w:t>'.htmlspecialchars($line,ENT_XML1|ENT_QUOTES,'UTF-8').'</w:t></w:r></w:p>';}
    $doc='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr></w:body></w:document>';
    $types='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>';
    $rels='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
    $stored=bin2hex(random_bytes(24)); $path=rtrim($config['upload_dir'],'/\\').DIRECTORY_SEPARATOR.$stored; $zip=new ZipArchive(); if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('No se pudo generar la constancia de aprobación.'); $zip->addFromString('[Content_Types].xml',$types); $zip->addFromString('_rels/.rels',$rels); $zip->addFromString('word/document.xml',$doc); $zip->close();
    $name='Sello_Jefatura_'.$request['code'].'.docx'; $mime='application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    $pdo->prepare('INSERT INTO documentos (request_id,uploaded_by,original_name,stored_name,mime_type,file_size) VALUES (?,?,?,?,?,?)')->execute([$request['id'],$user['id'],$name,$stored,$mime,filesize($path)?:0]);
    $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,?,?,'documento',?)")->execute([$request['id'],$user['id'],$request['current_step'],$request['current_step'],'Constancia Word con sello '.$approvalCode]);
}
function create_stage_approval_word(PDO $pdo,array $config,array $request,array $user,string $stage,string $approverTitle,string $approvedAt,string $approvalCode): void {
    if(!class_exists('ZipArchive')) throw new RuntimeException('El servidor PHP necesita habilitar ZipArchive para generar el sello de aprobación.');
    $stageTitle=$stage==='presupuesto'?'Presupuesto':'Planificación';
    $templateName=$stage==='presupuesto'?'Presupuestos_Certificado_Presupuestaria-v3.docx':'Planificacion_Certificado_POA-v3.docx';
    $templatePath=__DIR__.DIRECTORY_SEPARATOR.'templates'.DIRECTORY_SEPARATOR.$templateName;
    if(!is_file($templatePath)) throw new RuntimeException('No está instalada la plantilla Word de '.$stageTitle.' en backend/templates.');

    $uploadDir=rtrim($config['upload_dir'],'/\\');
    $sourcePath=$templatePath;
    $stageQuery=$pdo->prepare("SELECT created_at FROM historial_flujo WHERE request_id=? AND to_step=? AND action='derivado' ORDER BY id DESC LIMIT 1");
    $stageQuery->execute([$request['id'],$request['current_step']]);
    $stageStartedAt=$stageQuery->fetchColumn();
    if($stageStartedAt){
        $documentQuery=$pdo->prepare("SELECT stored_name FROM documentos WHERE request_id=? AND uploaded_by=? AND deleted_at IS NULL AND created_at>=? AND LOWER(original_name) LIKE '%.docx' AND original_name NOT LIKE 'Sello_%' ORDER BY id DESC LIMIT 1");
        $documentQuery->execute([$request['id'],$user['id'],$stageStartedAt]);
        $uploadedWord=$documentQuery->fetchColumn();
        if($uploadedWord){$candidate=$uploadDir.DIRECTORY_SEPARATOR.$uploadedWord;if(is_file($candidate))$sourcePath=$candidate;}
    }

    $zip=new ZipArchive(); $stored=bin2hex(random_bytes(24)); $path=$uploadDir.DIRECTORY_SEPARATOR.$stored;
    if(!copy($sourcePath,$path)) throw new RuntimeException('No se pudo preparar el documento sellado de '.$stageTitle.'.');
    if($zip->open($path)!==true) throw new RuntimeException('No se pudo abrir el documento Word de '.$stageTitle.'.');
    $document=$zip->getFromName('word/document.xml');
    if($document===false) { $zip->close(); throw new RuntimeException('El archivo Word de '.$stageTitle.' no contiene un documento válido.'); }

    $approvedAtText=(new DateTimeImmutable($approvedAt,new DateTimeZone('America/La_Paz')))->format('d/m/Y H:i:s');
    $stamp='<w:p><w:pPr><w:spacing w:before="80" w:after="80" w:line="200" w:lineRule="auto"/><w:ind w:left="120" w:right="120"/><w:shd w:val="clear" w:color="auto" w:fill="EAF5EE"/><w:pBdr><w:top w:val="single" w:sz="10" w:space="4" w:color="24724D"/><w:left w:val="single" w:sz="10" w:space="5" w:color="24724D"/><w:bottom w:val="single" w:sz="10" w:space="4" w:color="24724D"/><w:right w:val="single" w:sz="10" w:space="5" w:color="24724D"/></w:pBdr></w:pPr>';
    $stamp.='<w:r><w:rPr><w:b/><w:color w:val="176342"/><w:sz w:val="18"/></w:rPr><w:t>'.htmlspecialchars('SELLO DIGITAL DE APROBACIÓN · '.$stageTitle,ENT_XML1|ENT_QUOTES,'UTF-8').'</w:t></w:r>';
    $stamp.='<w:r><w:br/></w:r><w:r><w:rPr><w:sz w:val="16"/><w:color w:val="244235"/></w:rPr><w:t>'.htmlspecialchars('Expediente: '.$request['code'].' · Objeto: '.$request['subject'],ENT_XML1|ENT_QUOTES,'UTF-8').'</w:t></w:r>';
    $stamp.='<w:r><w:br/></w:r><w:r><w:rPr><w:sz w:val="16"/><w:color w:val="244235"/></w:rPr><w:t>'.htmlspecialchars('Aprobado por: '.$user['name'].' · Cargo: '.$approverTitle,ENT_XML1|ENT_QUOTES,'UTF-8').'</w:t></w:r>';
    $stamp.='<w:r><w:br/></w:r><w:r><w:rPr><w:sz w:val="16"/><w:color w:val="244235"/></w:rPr><w:t>'.htmlspecialchars('Fecha y hora: '.$approvedAtText.' · Folio: '.$approvalCode,ENT_XML1|ENT_QUOTES,'UTF-8').'</w:t></w:r></w:p>';
    $sectionPosition=strrpos($document,'<w:sectPr');
    if($sectionPosition!==false) $document=substr_replace($document,$stamp,$sectionPosition,0);
    else $document=str_replace('</w:body>',$stamp.'</w:body>',$document);
    if(!$zip->addFromString('word/document.xml',$document)) { $zip->close(); throw new RuntimeException('No se pudo agregar el sello al documento.'); }
    $zip->close();
    $name='Sello_'.$stage.'_'.$request['code'].'.docx'; $mime='application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    $pdo->prepare('INSERT INTO documentos (request_id,uploaded_by,original_name,stored_name,mime_type,file_size) VALUES (?,?,?,?,?,?)')->execute([$request['id'],$user['id'],$name,$stored,$mime,filesize($path)?:0]);
    $sourceLabel=$sourcePath===$templatePath?'plantilla del área':'formulario Word adjunto';
    $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,?,?,'documento',?)")->execute([$request['id'],$user['id'],$request['current_step'],$request['current_step'],'Sello de aprobación incorporado al '.$sourceLabel.' · '.$approvalCode]);
}
function create_request_folder(PDO $pdo,array $config,array $request): void {
    $code=preg_replace('/[^A-Za-z0-9_-]/','_', (string)$request['code']); $root=rtrim($config['upload_dir'],'/\\').DIRECTORY_SEPARATOR.'expedientes'; $folder=$root.DIRECTORY_SEPARATOR.$code;
    if(!is_dir($root)&&!mkdir($root,0750,true)&&!is_dir($root)) throw new RuntimeException('No se pudo crear la carpeta de expedientes.');
    if(!is_dir($folder)&&!mkdir($folder,0750,true)&&!is_dir($folder)) throw new RuntimeException('No se pudo crear la carpeta final del expediente.');
    $stmt=$pdo->prepare('SELECT id,original_name,stored_name FROM documentos WHERE request_id=? AND deleted_at IS NULL ORDER BY id'); $stmt->execute([(int)$request['id']]);
    foreach($stmt->fetchAll() as $doc){$source=rtrim($config['upload_dir'],'/\\').DIRECTORY_SEPARATOR.$doc['stored_name']; if(!is_file($source)) continue; $name=sprintf('%03d_%s',(int)$doc['id'],basename((string)$doc['original_name'])); if(!copy($source,$folder.DIRECTORY_SEPARATOR.$name)) throw new RuntimeException('No se pudo reunir un documento en la carpeta final del expediente.');}
}
function create_stage_word(PDO $pdo,array $config,array $request,array $user,string $stage): void {
    if(!class_exists('ZipArchive')) throw new RuntimeException('El servidor PHP necesita habilitar ZipArchive para generar los documentos de Presupuesto y Planificación.');
    $stageTitle=$stage==='presupuesto'?'Presupuesto':'Planificación'; $code='CAM-AUTO-'.strtoupper($stage).'-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
    $paragraphs=['CAJA DE SALUD DE CAMINOS','DOCUMENTO DE '.$stageTitle,'Expediente: '.$request['code'],'Objeto de contratación: '.$request['subject'],'Modalidad: '.$request['modality'],'Unidad solicitante: '.$request['requester_area'],'Descripción: '.($request['description']?:'Sin descripción adicional.'),'Responsable de generación: '.$user['name'],'Fecha de generación: '.date('d/m/Y H:i'),'Sello de generación: '.$code,'\nRevisión del área:'];
    $escape=static fn(string $value):string=>htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8'); $body=''; foreach($paragraphs as $line){$preserve=str_starts_with($line,' ')?' xml:space="preserve"':''; $body.='<w:p><w:r><w:t'.$preserve.'>'.$escape($line).'</w:t></w:r></w:p>';}
    $document='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr></w:body></w:document>';
    $types='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>';
    $rels='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
    $stored=bin2hex(random_bytes(24)); $path=rtrim($config['upload_dir'],'/\\').DIRECTORY_SEPARATOR.$stored; $zip=new ZipArchive(); if($zip->open($path,ZipArchive::CREATE|ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('No se pudo generar el documento de '.$stageTitle.'.'); $zip->addFromString('[Content_Types].xml',$types); $zip->addFromString('_rels/.rels',$rels); $zip->addFromString('word/document.xml',$document); $zip->close();
    $name='Informe_'.$stage.'_'.$request['code'].'.docx'; $mime='application/vnd.openxmlformats-officedocument.wordprocessingml.document'; $size=filesize($path)?:0;
    $pdo->prepare('INSERT INTO documentos (request_id,uploaded_by,original_name,stored_name,mime_type,file_size) VALUES (?,?,?,?,?,?)')->execute([$request['id'],$user['id'],$name,$stored,$mime,$size]);
    add_note($pdo,(int)$request['id'],(int)$user['id'],'sistema','Documento Word de '.$stageTitle.' generado automáticamente. Sello '.$code.'.');
    $pdo->prepare("INSERT INTO historial_flujo (request_id,actor_id,from_step,to_step,action,details) VALUES (?,?,?,?,'documento',?)")->execute([$request['id'],$user['id'],$request['current_step']+1,$request['current_step']+1,'Generado '.$name.' · '.$code]);
}
function respond(array $data,int $status=200): never { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function fail(int $status,string $message): never { respond(['error'=>$message],$status); }
function require_admin(array $user): void { if($user['role']!=='superadmin') fail(403,'Solo el superadministrador puede administrar usuarios.'); }
function normalize_role(string $role): string { $roles=['solicitante','jefe-medico','adm-financiero','presupuesto','planificacion','contrataciones','recepcion','contabilidad','superadmin']; return in_array($role,$roles,true)?$role:'solicitante'; }
function role_area(string $role): string { return match($role) { 'solicitante'=>'unidad-solicitante', 'recepcion'=>'recepcion-pagos', 'superadmin'=>'global', 'jefe-medico','adm-financiero','presupuesto','planificacion','contrataciones','contabilidad'=>$role, default=>'unidad-solicitante' }; }
function current_user(PDO $pdo): array { if (empty($_SESSION['user_id'])) fail(401,'Inicia sesión para continuar.'); $stmt=$pdo->prepare('SELECT id,username,name,role,area,department FROM usuarios WHERE id=? AND active=1'); $stmt->execute([$_SESSION['user_id']]); $user=$stmt->fetch(); if (!$user) fail(401,'La sesión ya no es válida.'); $user['role']=normalize_role((string)$user['role']); if(in_array($user['role'],['recepcion','contabilidad'],true)) fail(403,'El recorrido habilitado del sistema llega hasta Contrataciones.'); $user['area']=role_area($user['role']); return $user; }
function steps_for(string $modality): array { return [['id'=>'unidad-solicitante','title'=>'Unidad Solicitante'],['id'=>'jefe-medico','title'=>'Jefatura Médica'],['id'=>'adm-financiero','title'=>'Administración Financiera'],['id'=>'presupuesto','title'=>'Presupuesto'],['id'=>'planificacion','title'=>'Planificación'],['id'=>'contrataciones','title'=>'Contrataciones']]; }
function stage_index(string $area,string $modality): int { foreach(steps_for($modality) as $i=>$step) if($step['id']===$area) return $i; return -1; }
function required_advance_uploads(array $request): int {
    $step=(int)$request['current_step'];
    if($step===0) return $request['modality']==='D.S. 4505'?5:4;
    if($step===3) return 2;
    if($step===4) {
        preg_match('/MONTO REFERENCIAL BS:\s*([\d.]+)/i',(string)($request['description']??''),$match);
        return isset($match[1])&&((float)$match[1]>20000)?2:1;
    }
    if($step===5) return $request['modality']==='D.S. 4505'?1:2;
    return 0;
}
function documents_uploaded_this_stage(PDO $pdo,array $request,array $user): int {
    $start=$pdo->prepare("SELECT MAX(created_at) FROM historial_flujo WHERE request_id=? AND to_step=? AND action IN ('derivado','reenviado')");
    $start->execute([(int)$request['id'],(int)$request['current_step']]);
    $stageStartedAt=$start->fetchColumn();
    if(!$stageStartedAt) return 0;
    $count=$pdo->prepare('SELECT COUNT(*) FROM documentos WHERE request_id=? AND uploaded_by=? AND deleted_at IS NULL AND created_at>=?');
    $count->execute([(int)$request['id'],(int)$user['id'],$stageStartedAt]);
    return (int)$count->fetchColumn();
}
function assert_can_view(PDO $pdo,array $user,array $request): void {
    // Cualquier perfil autenticado puede consultar expedientes y documentos.
    // Los cambios siguen protegidos por assert_can_edit() y las reglas de etapa.
}
function assert_can_edit(array $user,array $request): void { if($request['status']==='Completado') fail(409,'El expediente está completado.'); if($user['role']==='superadmin'&&$user['area']==='global') return; if($user['area']!==role_area($user['role'])) fail(403,'El rol y el área de tu cuenta no coinciden.'); if($user['role']==='solicitante'&&(int)$user['id']===(int)$request['requester_id'] && (int)$request['current_step']===0) return; if($user['role']!=='solicitante'&&stage_index($user['area'],$request['modality'])===(int)$request['current_step']) return; fail(403,'Tu perfil no puede modificar la etapa actual.'); }
function add_note(PDO $pdo,int $requestId,int $userId,string $kind,string $message): void { $pdo->prepare('INSERT INTO notas_solicitud (request_id,author_id,kind,message) VALUES (?,?,?,?)')->execute([$requestId,$userId,$kind,$message]); }
function notify_user(PDO $pdo,int $recipient,int $requestId,string $title,string $message): void { if($recipient>0) $pdo->prepare('INSERT INTO notificaciones (recipient_id,request_id,title,message) VALUES (?,?,?,?)')->execute([$recipient,$requestId,$title,$message]); }
function role_for_area(string $area): ?string { return match($area) { 'unidad-solicitante'=>'solicitante', 'recepcion-pagos'=>'recepcion', 'jefe-medico','adm-financiero','presupuesto','planificacion','contrataciones','contabilidad'=>$area, default=>null }; }
function area_user_ids(PDO $pdo,string $area): array { $role=role_for_area($area); if($role===null)return []; $stmt=$pdo->prepare('SELECT id FROM usuarios WHERE role=? AND active=1 ORDER BY id'); $stmt->execute([$role]); return array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN)); }
function find_request(PDO $pdo,int $id): ?array { $stmt=$pdo->prepare('SELECT r.*,u.username AS requester,u.name AS requester_name FROM solicitudes r JOIN usuarios u ON u.id=r.requester_id WHERE r.id=?'); $stmt->execute([$id]); $row=$stmt->fetch(); return $row?hydrate_request($pdo,$row):null; }
function hydrate_requests(PDO $pdo,array $rows): array {
    if (!$rows) return [];
    $ids=array_map(static fn(array $row): int => (int)$row['id'],$rows);
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $grouped=['notes'=>[],'documents'=>[],'history'=>[],'approval'=>[],'stageApprovals'=>[]];
    foreach($ids as $id){foreach(array_keys($grouped) as $key)$grouped[$key][$id]=[];}

    $stmt=$pdo->prepare("SELECT n.request_id AS requestId,n.id,u.name AS author,u.area,n.message,n.created_at AS createdAt,n.kind FROM notas_solicitud n JOIN usuarios u ON u.id=n.author_id WHERE n.request_id IN ($marks) ORDER BY n.request_id,n.created_at,n.id");
    $stmt->execute($ids); foreach($stmt->fetchAll() as $item){$id=(int)$item['requestId'];unset($item['requestId']);$grouped['notes'][$id][]=$item;}

    $stmt=$pdo->prepare("SELECT d.request_id AS requestId,d.id,d.original_name AS name,d.mime_type AS type,d.file_size AS size,d.created_at,u.username AS uploadedBy,v.validation_code AS validationCode,v.validated_at AS validatedAt,vu.name AS validatedBy,v.note AS validationNote FROM documentos d JOIN usuarios u ON u.id=d.uploaded_by LEFT JOIN (SELECT document_id,MAX(id) AS id FROM validaciones_documento GROUP BY document_id) latest ON latest.document_id=d.id LEFT JOIN validaciones_documento v ON v.id=latest.id LEFT JOIN usuarios vu ON vu.id=v.validator_id WHERE d.request_id IN ($marks) AND d.deleted_at IS NULL ORDER BY d.request_id,d.id");
    $stmt->execute($ids); foreach($stmt->fetchAll() as $item){$id=(int)$item['requestId'];unset($item['requestId']);$grouped['documents'][$id][]=$item;}

    $stmt=$pdo->prepare("SELECT h.request_id AS requestId,h.id,h.from_step AS fromStep,h.to_step AS toStep,h.action,h.details,h.created_at AS createdAt,u.name AS actor,u.area AS actorArea FROM historial_flujo h JOIN usuarios u ON u.id=h.actor_id WHERE h.request_id IN ($marks) ORDER BY h.request_id,h.created_at,h.id");
    $stmt->execute($ids); foreach($stmt->fetchAll() as $item){$id=(int)$item['requestId'];unset($item['requestId']);$grouped['history'][$id][]=$item;}

    $stmt=$pdo->prepare("SELECT a.request_id AS requestId,a.approval_code AS code,a.note,u.name AS approver,a.approved_at AS approvedAt FROM aprobaciones_solicitud a JOIN usuarios u ON u.id=a.approver_id WHERE a.request_id IN ($marks) ORDER BY a.request_id,a.approved_at DESC,a.id DESC");
    $stmt->execute($ids); foreach($stmt->fetchAll() as $item){$id=(int)$item['requestId'];unset($item['requestId']);if(!$grouped['approval'][$id])$grouped['approval'][$id]=$item;}

    $stmt=$pdo->prepare("SELECT a.request_id AS requestId,a.stage,u.name AS approver,a.approver_title AS approverTitle,a.approved_at AS approvedAt,a.approval_code AS code FROM aprobaciones_etapa a JOIN usuarios u ON u.id=a.approver_id WHERE a.request_id IN ($marks) ORDER BY a.request_id,a.approved_at,a.id");
    $stmt->execute($ids); foreach($stmt->fetchAll() as $item){$id=(int)$item['requestId'];unset($item['requestId']);$grouped['stageApprovals'][$id][]=$item;}

    foreach($rows as &$row){$id=(int)$row['id'];foreach($grouped as $key=>$items)$row[$key]=$items[$id]??[];if(!$row['approval'])$row['approval']=null;$row['currentStep']=(int)$row['current_step'];$row['requesterArea']=$row['requester_area'];$row['createdAt']=$row['created_at'];unset($row['requester_area']);}
    unset($row); return $rows;
}
function hydrate_request(PDO $pdo,array $row): array { return hydrate_requests($pdo,[$row])[0]; }
