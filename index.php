<?php
/**
 * Telegram Dating Bot (Polling Version)
 * Storage: users.json
 */

set_time_limit(0);
date_default_timezone_set('UTC');

// ================= CONFIG =================
$botToken = getenv("BOT_TOKEN");
if (!$botToken) die("BOT_TOKEN missing");

$apiURL = "https://api.telegram.org/bot$botToken/";
$usersFile = __DIR__ . "/users.json";
$errorFile = __DIR__ . "/error.log";

// ================= ERROR LOGGING =================
ini_set("log_errors", 1);
ini_set("error_log", $errorFile);

// ================= HELPERS =================
function apiRequest($method, $data = [])
{
    global $apiURL;

    $ch = curl_init($apiURL . $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    $response = curl_exec($ch);

    if (curl_error($ch)) {
        error_log("Curl error: " . curl_error($ch));
    }

    curl_close($ch);
    return json_decode($response, true);
}

function loadUsers()
{
    global $usersFile;

    if (!file_exists($usersFile)) {
        file_put_contents($usersFile, json_encode([]));
    }

    $data = json_decode(file_get_contents($usersFile), true);
    if (!$data) $data = [];

    return $data;
}

function saveUsers($users)
{
    global $usersFile;
    file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT));
}

function findUser($id, &$users)
{
    foreach ($users as &$u) {
        if ($u["id"] == $id) return $u;
    }
    return null;
}

function sendMessage($chatId, $text, $keyboard = null)
{
    $data = [
        "chat_id" => $chatId,
        "text" => $text,
        "parse_mode" => "HTML"
    ];

    if ($keyboard) {
        $data["reply_markup"] = json_encode($keyboard);
    }

    apiRequest("sendMessage", $data);
}

// ================= KEYBOARDS =================
function mainMenu()
{
    return [
        "keyboard" => [
            [["👤 My Profile"], ["🔎 Discover"]],
            [["💎 Premium"], ["ℹ️ Help"]]
        ],
        "resize_keyboard" => true
    ];
}

// ================= START POLLING =================
$offset = 0;

echo "Bot started...\n";

while (true) {

    $updates = apiRequest("getUpdates", [
        "timeout" => 25,
        "offset" => $offset + 1
    ]);

    if (!isset($updates["result"])) {
        sleep(2);
        continue;
    }

    foreach ($updates["result"] as $update) {

        $offset = $update["update_id"];

        if (!isset($update["message"])) continue;

        $msg = $update["message"];
        $chatId = $msg["chat"]["id"];
        $text = trim($msg["text"] ?? "");

        $users = loadUsers();
        $user = findUser($chatId, $users);

        // ================= NEW USER =================
        if (!$user) {
            $users[] = [
                "id" => $chatId,
                "name" => $msg["from"]["first_name"] ?? "",
                "joined" => time(),
                "premium" => false,
                "likes_today" => 0
            ];
            saveUsers($users);

            sendMessage(
                $chatId,
                "❤️ Welcome to the Dating Bot!\nYour profile has been created.",
                mainMenu()
            );
            continue;
        }

        // ================= COMMANDS =================
        if ($text == "/start") {
            sendMessage(
                $chatId,
                "Welcome back ❤️",
                mainMenu()
            );
            continue;
        }

        // ================= PROFILE =================
        if ($text == "👤 My Profile") {

            $premium = $user["premium"] ? "Yes 💎" : "No";

            $info = "👤 <b>Your Profile</b>\n";
            $info .= "Name: " . htmlspecialchars($user["name"]) . "\n";
            $info .= "Premium: $premium\n";
            $info .= "Joined: " . date("d M Y", $user["joined"]);

            sendMessage($chatId, $info, mainMenu());
            continue;
        }

        // ================= DISCOVER =================
        if ($text == "🔎 Discover") {

            if (!$user["premium"] && $user["likes_today"] >= 5) {
                sendMessage(
                    $chatId,
                    "🔥 Daily limit reached!\nUpgrade to premium for unlimited likes.",
                    mainMenu()
                );
                continue;
            }

            sendMessage(
                $chatId,
                "❤️ Imagine profiles here.\n(Swipe system comes next upgrade)",
                mainMenu()
            );

            // increment like counter
            foreach ($users as &$u) {
                if ($u["id"] == $chatId) {
                    $u["likes_today"] += 1;
                }
            }
            saveUsers($users);

            continue;
        }

        // ================= PREMIUM =================
        if ($text == "💎 Premium") {
            sendMessage(
                $chatId,
                "💎 Premium unlocks:\n• Unlimited likes\n• See who liked you\n• Priority visibility\n\nPayment integration can be added.",
                mainMenu()
            );
            continue;
        }

        // ================= HELP =================
        if ($text == "ℹ️ Help") {
            sendMessage(
                $chatId,
                "Use the menu buttons to navigate ❤️",
                mainMenu()
            );
            continue;
        }

        // ================= DEFAULT =================
        sendMessage(
            $chatId,
            "Please use the menu ❤️",
            mainMenu()
        );
    }

    sleep(2);
}
