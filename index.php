<?php
// Bot configuration
$bot_token = getenv('BOT_TOKEN') ?: 'Place_Your_Token_Here';
define('BOT_TOKEN', $bot_token);
define('API_URL', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');
define('USERS_FILE', _DIR_ . '/../users.json');
define('ERROR_LOG', _DIR_ . '/../error.log');

// Ensure data files exist and have proper permissions
if (!file_exists(USERS_FILE)) {
    file_put_contents(USERS_FILE, json_encode([]));
    chmod(USERS_FILE, 0666);
}
if (!file_exists(ERROR_LOG)) {
    file_put_contents(ERROR_LOG, '');
    chmod(ERROR_LOG, 0666);
}

// Set content type
header('Content-Type: application/json');

// Error logging
function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(ERROR_LOG, "[$timestamp] $message\n", FILE_APPEND);
    error_log($message); // Also log to system error log
}

// Data management
function loadUsers() {
    try {
        if (!file_exists(USERS_FILE)) {
            file_put_contents(USERS_FILE, json_encode([]));
            chmod(USERS_FILE, 0666);
        }
        $data = file_get_contents(USERS_FILE);
        return json_decode($data, true) ?: [];
    } catch (Exception $e) {
        logError("Load users failed: " . $e->getMessage());
        return [];
    }
}

function saveUsers($users) {
    try {
        $result = file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
        if ($result === false) {
            throw new Exception("Failed to write to users file");
        }
        return true;
    } catch (Exception $e) {
        logError("Save users failed: " . $e->getMessage());
        return false;
    }
}

// Message sending with inline keyboard
function sendMessage($chat_id, $text, $keyboard = null) {
    try {
        $params = [
            'chat_id' => $chat_id,
            'text' => $text,
            'parse_mode' => 'HTML'
        ];
        
        if ($keyboard) {
            $params['reply_markup'] = json_encode([
                'inline_keyboard' => $keyboard
            ]);
        }
        
        $url = API_URL . 'sendMessage?' . http_build_query($params);
        $response = file_get_contents($url);
        return $response !== false;
    } catch (Exception $e) {
        logError("Send message failed: " . $e->getMessage());
        return false;
    }
}

// Answer callback query to remove loading state
function answerCallbackQuery($callback_query_id) {
    try {
        $url = API_URL . 'answerCallbackQuery?callback_query_id=' . $callback_query_id;
        file_get_contents($url);
        return true;
    } catch (Exception $e) {
        logError("Answer callback failed: " . $e->getMessage());
        return false;
    }
}

// Main keyboard
function getMainKeyboard() {
    return [
        [['text' => '💰 Earn', 'callback_data' => 'earn'], ['text' => '💳 Balance', 'callback_data' => 'balance']],
        [['text' => '🏆 Leaderboard', 'callback_data' => 'leaderboard'], ['text' => '👥 Referrals', 'callback_data' => 'referrals']],
        [['text' => '🏧 Withdraw', 'callback_data' => 'withdraw'], ['text' => '❓ Help', 'callback_data' => 'help']]
    ];
}

// Process webhook update
function processUpdate($update) {
    $users = loadUsers();
    
    if (isset($update['message'])) {
        $chat_id = $update['message']['chat']['id'];
        $text = trim($update['message']['text'] ?? '');
        
        // Create new user if doesn't exist
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null
            ];
        }
        
        if (strpos($text, '/start') === 0) {
            $ref = explode(' ', $text)[1] ?? null;
            if ($ref && !$users[$chat_id]['referred_by']) {
                foreach ($users as $id => $user) {
                    if ($user['ref_code'] === $ref && $id != $chat_id) {
                        $users[$chat_id]['referred_by'] = $id;
                        $users[$id]['referrals']++;
                        $users[$id]['balance'] += 50; // Referral bonus
                        sendMessage($id, "🎉 New referral! +50 points bonus!");
                        break;
                    }
                }
            }
            
            $msg = "Welcome to Earning Bot! 🚀\n\nEarn points, invite friends, and withdraw your earnings!\n\nYour referral code: <b>{$users[$chat_id]['ref_code']}</b>\n\nUse the buttons below to get started!";
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
        
    } elseif (isset($update['callback_query'])) {
        $callback_query = $update['callback_query'];
        $chat_id = $callback_query['message']['chat']['id'];
        $data = $callback_query['data'];
        $callback_id = $callback_query['id'];
        
        // Answer callback query first
        answerCallbackQuery($callback_id);
        
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null
            ];
        }
        
        switch ($data) {
            case 'earn':
                $time_diff = time() - $users[$chat_id]['last_earn'];
                if ($time_diff < 60) {
                    $remaining = 60 - $time_diff;
                    $msg = "⏳ Please wait $remaining seconds before earning again!";
                } else {
                    $earn = 10;
                    $users[$chat_id]['balance'] += $earn;
                    $users[$chat_id]['last_earn'] = time();
                    $msg = "✅ You earned $earn points!\n\n💰 New balance: <b>{$users[$chat_id]['balance']}</b> points";
                }
                break;
                
            case 'balance':
                $msg = "💳 <b>Your Balance</b>\n\n💰 Points: <b>{$users[$chat_id]['balance']}</b>\n👥 Referrals: <b>{$users[$chat_id]['referrals']}</b>\n\nKeep earning to increase your balance!";
                break;
                
            case 'leaderboard':
                $sorted_users = [];
                foreach ($users as $id => $user) {
                    $sorted_users[$id] = $user['balance'];
                }
                arsort($sorted_users);
                $top = array_slice($sorted_users, 0, 5, true);
                
                $msg = "🏆 <b>Top Earners</b>\n\n";
                $i = 1;
                foreach ($top as $id => $bal) {
                    $user_display = strlen($id) > 6 ? substr($id, 0, 6) . '...' : $id;
                    $msg .= "$i. User $user_display: <b>$bal</b> points\n";
                    $i++;
                }
                if (empty($top)) {
                    $msg .= "No users yet! Be the first to earn points!";
                }
                break;
                
            case 'referrals':
                $bot_username = explode(':', BOT_TOKEN)[0];
                $invite_link = "https://t.me/{$bot_username}?start={$users[$chat_id]['ref_code']}";
                
                $msg = "👥 <b>Referral System</b>\n\n";
                $msg .= "🔗 Your code: <code>{$users[$chat_id]['ref_code']}</code>\n";
                $msg .= "👥 Referrals: <b>{$users[$chat_id]['referrals']}</b>\n";
                $msg .= "🎁 Bonus: <b>50 points</b> per referral\n\n";
                $msg .= "Invite link:\n<code>$invite_link</code>\n\n";
                $msg .= "Share this link with friends and earn 50 points for each new user!";
                break;
                
            case 'withdraw':
                $min = 100;
                $balance = $users[$chat_id]['balance'];
                
                if ($balance < $min) {
                    $needed = $min - $balance;
                    $msg = "🏧 <b>Withdrawal</b>\n\n";
                    $msg .= "📊 Minimum: <b>$min</b> points\n";
                    $msg .= "💰 Your balance: <b>$balance</b> points\n";
                    $msg .= "🎯 Need: <b>$needed</b> more points\n\n";
                    $msg .= "Keep earning and inviting friends to reach the minimum!";
                } else {
                    $amount = $balance;
                    $users[$chat_id]['balance'] = 0;
                    $msg = "🏧 <b>Withdrawal Requested!</b>\n\n";
                    $msg .= "💰 Amount: <b>$amount</b> points\n";
                    $msg .= "✅ Status: Pending approval\n\n";
                    $msg .= "Our team will process your withdrawal within 24 hours.\n";
                    $msg .= "Thank you for using our bot!";
                }
                break;
                
            case 'help':
                $msg = "❓ <b>Help Center</b>\n\n";
                $msg .= "💰 <b>Earn</b>: Get 10 points every minute\n";
                $msg .= "👥 <b>Refer</b>: Earn 50 points for each friend\n";
                $msg .= "🏧 <b>Withdraw</b>: Minimum 100 points required\n";
                $msg .= "🏆 <b>Leaderboard</b>: Compete with other users\n\n";
                $msg .= "Use the buttons below to navigate the bot!";
                break;
                
            default:
                $msg = "❓ Unknown command. Please use the buttons below.";
        }
        
        sendMessage($chat_id, $msg, getMainKeyboard());
    }
    
    saveUsers($users);
}

// Handle webhook
try {
    $input = file_get_contents('php://input');
    $update = json_decode($input, true);

    if ($update) {
        processUpdate($update);
        echo json_encode(['status' => 'success', 'processed' => true]);
    } else {
        // Health check endpoint for Render.com
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            echo json_encode([
                'status' => 'online',
                'timestamp' => time(),
                'service' => 'Telegram Bot Webhook',
                'environment' => getenv('RENDER') ? 'production' : 'development'
            ]);
        } else {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid update data']);
        }
    }
} catch (Exception $e) {
    logError("Webhook processing failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
}
?>