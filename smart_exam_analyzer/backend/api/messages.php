<?php
// ============================================================
//  backend/api/messages.php
//  GET  → contacts list OR conversation with ?with=id
//  POST → send message {receiver_id, message}
// ============================================================

require_once '../config/helpers.php';
require_once '../config/db.php';

$user=$requireAuth=requireAuth();
$db=getDB();
$method=$_SERVER['REQUEST_METHOD'];

if($method==='GET'){
    // Single conversation
    if(!empty($_GET['with'])){
        $oth=(int)$_GET['with'];
        // Mark as read
        $stmt=$db->prepare('UPDATE messages SET is_read=1 WHERE sender_id=? AND receiver_id=?');
        $stmt->bind_param('ii',$oth,$user['id']);$stmt->execute();$stmt->close();
        // Fetch
        $stmt=$db->prepare('SELECT m.*,u.name AS sender_name,u.photo AS sender_photo FROM messages m JOIN users u ON m.sender_id=u.id WHERE (m.sender_id=? AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=?) ORDER BY m.sent_at ASC');
        $stmt->bind_param('iiii',$user['id'],$oth,$oth,$user['id']);$stmt->execute();
        $msgs=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
        respond(true,'OK',$msgs);
    }
    // Contacts list
    $id=$user['id'];
    $stmt=$db->prepare("SELECT DISTINCT u.id,u.name,u.photo,u.role,
        (SELECT message FROM messages WHERE (sender_id=? AND receiver_id=u.id) OR (sender_id=u.id AND receiver_id=?) ORDER BY sent_at DESC LIMIT 1) AS last_msg,
        (SELECT sent_at FROM messages WHERE (sender_id=? AND receiver_id=u.id) OR (sender_id=u.id AND receiver_id=?) ORDER BY sent_at DESC LIMIT 1) AS last_time,
        (SELECT COUNT(*) FROM messages WHERE sender_id=u.id AND receiver_id=? AND is_read=0) AS unread
        FROM users u JOIN messages m ON (m.sender_id=u.id AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=u.id)
        WHERE u.id!=? ORDER BY last_time DESC");
    $stmt->bind_param('iiiiiiii',$id,$id,$id,$id,$id,$id,$id,$id);$stmt->execute();
    $contacts=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
    respond(true,'OK',$contacts);
}

if($method==='POST'){
    $body=getBody();
    $recvId=(int)($body['receiver_id']??0);
    $msg=clean($body['message']??'');
    if(!$recvId||!$msg) respond(false,'receiver_id and message required.');
    if($recvId===$user['id']) respond(false,'Cannot message yourself.');
    $stmt=$db->prepare('INSERT INTO messages (sender_id,receiver_id,message) VALUES(?,?,?)');
    $stmt->bind_param('iis',$user['id'],$recvId,$msg);
    if(!$stmt->execute()) respond(false,'Failed.');
    $id=$stmt->insert_id;$stmt->close();
    respond(true,'Sent.',['id'=>$id,'sender_id'=>$user['id'],'receiver_id'=>$recvId,'message'=>$msg,'sent_at'=>date('Y-m-d H:i:s')]);
}
