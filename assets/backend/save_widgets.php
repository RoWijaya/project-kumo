<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
$reply = static function(int $status, array $data): never { http_response_code($status); echo json_encode($data); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $reply(405,['error'=>'Method not allowed']);
$payload=json_decode((string)file_get_contents('php://input'),true);
if (!is_array($payload) || !kumo_csrf_valid($payload['csrf_token']??null)) $reply(403,['error'=>'Session expired. Refresh and try again.']);
$widgets=$payload['widgets']??null;
$allowed=['clock','weather','calendar','tasks','daily_schedule','notes','productivity'];
if (!is_array($widgets) || count($widgets)>30) $reply(422,['error'=>'Invalid widget layout']);
$userId=(int)$_SESSION['user_id'];
try {
  $conn->begin_transaction();
  $delete=$conn->prepare('DELETE FROM dashboard_widgets WHERE user_id=?'); $delete->bind_param('i',$userId); $delete->execute(); $delete->close();
  $insert=$conn->prepare('INSERT INTO dashboard_widgets(instance_id,user_id,widget_type,is_visible,display_order,size,config) VALUES(?,?,?,?,?,?,?)');
  $seenIds=[];
  foreach(array_values($widgets) as $order=>$widget){
    if(!is_array($widget)||!in_array($widget['type']??'', $allowed,true)) throw new InvalidArgumentException('Unsupported widget');
    $id=(string)($widget['id']??''); if(!preg_match('/^[a-f0-9-]{36}$/i',$id)) $id=bin2hex(random_bytes(16));
    if(isset($seenIds[$id])) throw new InvalidArgumentException('Duplicate widget instance'); $seenIds[$id]=true;
    $type=(string)$widget['type']; $visible=!empty($widget['visible'])?1:0;
    $size=(string)($widget['size']??'medium'); if(!in_array($size,['small','medium','wide'],true)) throw new InvalidArgumentException('Invalid widget size');
    $config=$widget['config']??[];
    if(!is_array($config)) throw new InvalidArgumentException('Invalid widget configuration');
    if($type==='weather') {
      if(array_diff(array_keys($config),['city'])) throw new InvalidArgumentException('Invalid weather configuration');
      if(isset($config['city']) && !is_string($config['city'])) throw new InvalidArgumentException('Invalid weather city');
      $city=trim((string)($config['city']??'')); if(mb_strlen($city)>80) throw new InvalidArgumentException('Weather city is too long');
      $config=['city'=>$city];
    } elseif($config!==[]) throw new InvalidArgumentException('This widget has no configurable options');
    $json=json_encode($config,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); $position=$order;
    $insert->bind_param('sisiiss',$id,$userId,$type,$visible,$position,$size,$json);
    $insert->execute();
  }
  $insert->close(); $conn->commit(); $reply(200,['success'=>true]);
} catch(Throwable $e){$conn->rollback();error_log('Widget layout save failed: '.$e->getMessage());$reply($e instanceof InvalidArgumentException?422:500,['error'=>$e instanceof InvalidArgumentException?$e->getMessage():'Widgets could not be saved']);}
