<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_role('customer');

$cafe_id = trim((string) ($_POST['cafe_id'] ?? $_GET['cafe_id'] ?? ''));
$product_id = trim((string) ($_POST['product_id'] ?? $_GET['product_id'] ?? ''));

if ($cafe_id === '') {
    header('Location: /cafes/discover.php');
    exit;
}

$pdo = (new Database())->connect();
$conversationModel = new Conversation($pdo);
$user_id = (string) $_SESSION['user_id'];
$conversation_id = $conversationModel->startOrReuse($user_id, $cafe_id);

$messageModel = new Message($pdo);
$cafe = (new Cafe($pdo))->getById($cafe_id);

if ($product_id !== '') {
    $pStmt = $pdo->prepare("SELECT product_name, base_price FROM products WHERE product_id = :pid AND cafe_id = :cid LIMIT 1");
    $pStmt->execute(['pid' => $product_id, 'cid' => $cafe_id]);
    $prod = $pStmt->fetch();
    if ($prod) {
        $conversationModel->requeueIfResolved($conversation_id, $user_id, 'customer');
        $askBody = "Hi! I'd like to ask about " . $prod['product_name'] . " (₱" . number_format((float) $prod['base_price'], 2) . ").";
        $sent_id = $messageModel->create($conversation_id, $user_id, 'text', $askBody);
        $conversationModel->touchLastMessageAt($conversation_id, $sent_id);
        $conversationModel->markRead($conversation_id, 'customer', $sent_id);
        if ($cafe && (string) $cafe['owner_user_id'] !== $user_id) {
            $senderName = trim((string) ($_SESSION['full_name'] ?? 'A customer'));
            (new Notification($pdo))->create(
                (string) $cafe['owner_user_id'],
                $senderName . ': ' . $askBody,
                '/chat/conversation.php?id=' . $conversation_id
            );
        }
    }
} elseif ($messageModel->countForConversation($conversation_id) === 0) {
    // Scripted auto-reply — fires once, only for a genuinely empty
    // conversation (brand new or reused-but-never-messaged), so a customer
    // never lands in silence while waiting for a seller to claim it.
    $messageModel->createSystem($conversation_id, $user_id, "Thanks for reaching out! A barista will be with you shortly.");

    // Nothing else pings the seller that a new inquiry landed in their
    // waiting queue — without this they'd only find out by sitting on
    // /queue/index.php watching its live counter.
    if ($cafe) {
        (new Notification($pdo))->create((string) $cafe['owner_user_id'], $_SESSION['full_name'] . ' sent a new inquiry — check your queue to reply.', '/queue/index.php');
    }
}

header("Location: /chat/conversation.php?id={$conversation_id}");
exit;
