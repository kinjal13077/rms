<?php
/**
 * Tasty Bites Assistant - rule-based chatbot backed by MySQL.
 *
 * Reads the user's message, detects the intent with keyword rules and
 * answers by running prepared SQL queries against the restaurant tables.
 * Everything is returned as JSON "messages" the chat widget renders.
 */
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/session.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Kolkata');

function send_json($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json(['messages' => [['type' => 'text', 'text' => 'Method not allowed.']]], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

// CSRF protection: the page embeds a per-session token that must come back.
$token = isset($input['token']) ? (string) $input['token'] : '';
if (empty($_SESSION['assistant_token']) || !hash_equals($_SESSION['assistant_token'], $token)) {
    send_json(['messages' => [['type' => 'text', 'text' => 'Your session has expired. Please refresh the page and try again.']]], 403);
}

// Simple rate limit: 40 requests per minute per session.
$now = time();
$hits = array_filter($_SESSION['assistant_hits'] ?? [], function ($t) use ($now) { return $t > $now - 60; });
if (count($hits) >= 40) {
    send_json(['messages' => [['type' => 'text', 'text' => "Whoa, that's a lot of messages! Please wait a few seconds and try again."]]], 429);
}
$hits[] = $now;
$_SESSION['assistant_hits'] = array_values($hits);

class Assistant
{
    private $conn;
    private $user;            // null for guests
    private $menuCache = null;

    const SLOT_START = '11:00';
    const SLOT_END = '22:00';
    const BOOKING_DAYS_AHEAD = 60;
    const NON_VEG_WORDS = ['chicken', 'mutton', 'fish', 'egg', 'prawn', 'lamb', 'meat', 'keema', 'rogan josh'];
    const STOPWORDS = ['show', 'me', 'details', 'detail', 'of', 'about', 'what', 'whats', 'is', 'the', 'price', 'prices',
        'tell', 'food', 'dish', 'dishes', 'item', 'items', 'want', 'i', 'a', 'an', 'do', 'you', 'have', 'info', 'information',
        'how', 'much', 'cost', 'costs', 'give', 'please', 'pls', 'plz', 'can', 'get', 'any', 'some', 'for', 'and', 'or',
        'with', 'to', 'in', 'on', 'it', 'its', 'my', 'your', 'there', 'available', 'serve', 'serves', 'order', 'find',
        'search', 'like', 'would', 'love', 'need', 'looking', 'try', 'taste', 'khana', 'hai', 'kya', 'ka', 'ki', 'ke'];

    public function __construct($conn)
    {
        $this->conn = $conn;
        if (isLoggedIn()) {
            $this->user = [
                'id' => (int) $_SESSION['user_id'],
                'name' => $_SESSION['full_name'] ?? 'there',
                'role' => $_SESSION['role'] ?? 'customer',
            ];
        }
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ---------------------------------------------------------------- */

    private function rows($sql, $types = '', $params = [])
    {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $out = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $out;
    }

    private function row($sql, $types = '', $params = [])
    {
        $r = $this->rows($sql, $types, $params);
        return $r ? $r[0] : null;
    }

    private function isAdmin()
    {
        return $this->user && $this->user['role'] === 'admin';
    }

    private function firstName()
    {
        $parts = preg_split('/\s+/', trim($this->user['name']));
        return $parts[0] ?: 'there';
    }

    private static function money($n)
    {
        return '₹' . number_format((float) $n, 2);
    }

    private static function image($image)
    {
        $image = trim((string) $image);
        if ($image === '' || $image === 'default.jpg') {
            return 'assets/img/placeholder.svg';
        }
        return itemImageUrl($image);
    }

    private static function text($text)
    {
        return ['type' => 'text', 'text' => $text];
    }

    private static function chip($label, $action, $payload = [])
    {
        return ['label' => $label, 'action' => $action, 'payload' => (object) $payload];
    }

    private static function chipText($label, $text = null)
    {
        return ['label' => $label, 'text' => $text ?? $label];
    }

    private static function chipLink($label, $href)
    {
        return ['label' => $label, 'href' => $href];
    }

    private function reply($messages, $chips = [])
    {
        $out = ['messages' => $messages, 'chips' => $chips];
        $out['cart_count'] = isset($_SESSION['cart']) ? (int) array_sum(array_column($_SESSION['cart'], 'quantity')) : 0;
        return $out;
    }

    private function loginCard($reason)
    {
        return ['type' => 'login', 'text' => $reason];
    }

    private function defaultChips()
    {
        if ($this->user) {
            $inCart = isset($_SESSION['cart']) ? (int) array_sum(array_column($_SESSION['cart'], 'quantity')) : 0;
            $chips = $inCart ? [self::chip('✅ Checkout (' . $inCart . ')', 'checkout')] : [];
            return array_merge($chips, [
                self::chip('🧾 My orders', 'my_orders'),
                self::chip('📅 My reservations', 'my_reservations'),
                self::chip('🍽️ Book a table', 'book_form'),
                self::chip('🔥 Popular dishes', 'popular'),
                self::chip('🛒 My cart', 'cart'),
            ]);
        }
        return [
            self::chip('🔥 Popular dishes', 'popular'),
            self::chip('📖 Browse menu', 'categories'),
            self::chip('🍽️ Book a table', 'book_form'),
            self::chipText('📦 Track my order', 'track my order'),
            self::chip('🕒 Opening hours', 'hours'),
        ];
    }

    /** All menu items with their category, loaded once per request. */
    private function menu()
    {
        if ($this->menuCache === null) {
            $this->menuCache = $this->rows(
                "SELECT m.item_id, m.item_name, m.description, m.price, m.image, m.availability,
                        m.category_id, c.category_name
                   FROM menu_items m
                   JOIN categories c ON c.category_id = m.category_id
                  ORDER BY m.item_name"
            );
        }
        return $this->menuCache;
    }

    public static function itemSummary($m)
    {
        return [
            'id' => (int) $m['item_id'],
            'name' => $m['item_name'],
            'price' => self::money($m['price']),
            'image' => self::image($m['image']),
            'category' => $m['category_name'],
            'available' => $m['availability'] === 'available',
        ];
    }

    private static function isNonVeg($m)
    {
        $hay = strtolower($m['item_name'] . ' ' . $m['description']);
        if (strpos($hay, 'veg or') !== false) {
            return false; // served both ways, e.g. "veg or chicken style"
        }
        foreach (self::NON_VEG_WORDS as $w) {
            if (preg_match('/\b' . preg_quote($w, '/') . 's?\b/', $hay)) {
                return true;
            }
        }
        return false;
    }

    private static function digits($s)
    {
        $d = preg_replace('/\D+/', '', (string) $s);
        return strlen($d) > 10 ? substr($d, -10) : $d;
    }

    /** Guests get a few identity checks before being told to slow down. */
    private function verifyAttemptAllowed()
    {
        $now = time();
        $tries = array_filter($_SESSION['assistant_verify'] ?? [], function ($t) use ($now) { return $t > $now - 900; });
        if (count($tries) >= 6) {
            return false;
        }
        $tries[] = $now;
        $_SESSION['assistant_verify'] = array_values($tries);
        return true;
    }

    private function timeSlots()
    {
        $slots = [];
        $t = strtotime(self::SLOT_START);
        $end = strtotime(self::SLOT_END);
        while ($t <= $end) {
            $slots[] = ['value' => date('H:i', $t), 'label' => date('h:i A', $t)];
            $t += 1800;
        }
        return $slots;
    }

    private function maxCapacity()
    {
        $r = $this->row("SELECT MAX(capacity) AS cap FROM restaurant_tables WHERE status = 'available'");
        return $r && $r['cap'] ? (int) $r['cap'] : 8;
    }

    /* ------------------------------------------------------------------
     * Entry point
     * ---------------------------------------------------------------- */

    public function handle($input)
    {
        $action = isset($input['action']) ? (string) $input['action'] : 'message';
        $p = isset($input['payload']) && is_array($input['payload']) ? $input['payload'] : [];

        switch ($action) {
            case 'welcome':         return $this->welcome();
            case 'help':            return $this->help();
            case 'item':            return $this->itemDetail((int) ($p['id'] ?? 0));
            case 'category':        return $this->categoryItems((int) ($p['id'] ?? 0));
            case 'categories':      return $this->categories();
            case 'popular':         return $this->popular();
            case 'hours':           return $this->hours();
            case 'contact':         return $this->contact();
            case 'book_form':       return $this->bookForm($p);
            case 'book':            return $this->book($p);
            case 'reservation':     return $this->reservation((int) ($p['id'] ?? 0), $p['phone'] ?? null);
            case 'order':           return $this->order((int) ($p['id'] ?? 0), $p['phone'] ?? null);
            case 'my_orders':       return $this->myOrders();
            case 'my_reservations': return $this->myReservations();
            case 'cart':            return $this->cart();
            case 'add_to_cart':     return $this->addToCart((int) ($p['id'] ?? 0));
            case 'checkout':        return $this->checkout();
            case 'cart_update':     return $this->cartUpdate((int) ($p['id'] ?? 0), (int) ($p['qty'] ?? 0));
            case 'place_order':     return $this->placeOrder((string) ($p['payment'] ?? ''), (string) ($p['nonce'] ?? ''));
            case 'message':
            default:
                $text = isset($input['text']) ? (string) $input['text'] : '';
                return $this->message(mb_substr(trim($text), 0, 300));
        }
    }

    /* ------------------------------------------------------------------
     * Intent detection for free text
     * ---------------------------------------------------------------- */

    private function message($raw)
    {
        $q = strtolower($raw);
        $q = preg_replace('/[^a-z0-9#₹:\/\-\s]/u', ' ', $q);
        $q = trim(preg_replace('/\s+/', ' ', $q));

        if ($q === '') {
            return $this->help();
        }
        if (preg_match('/^(hi+|hello|hey+|hola|namaste|yo|good (morning|afternoon|evening))\b/', $q)) {
            return $this->welcome();
        }
        if (preg_match('/\b(thank|thanks|thx|ty|great|awesome|nice|cool)\b/', $q) && str_word_count($q) <= 4) {
            return $this->reply([self::text("You're welcome! 😊 Anything else I can help you with?")], $this->defaultChips());
        }
        if (preg_match('/^(bye|goodbye|see you|tata)\b/', $q)) {
            return $this->reply([self::text('Bye! Hope to serve you soon at Tasty Bites. 🍽️')]);
        }
        if (preg_match('/\b(help|what can you do|options|commands)\b/', $q)) {
            return $this->help();
        }

        if (preg_match('/\b(checkout|check out|place (my |the )?order|confirm (my |the )?order|proceed to (pay|payment|checkout)|pay now|buy now|complete (my )?order)\b/', $q)) {
            return $this->checkout();
        }

        // Reservation / order lookups by ID: "reservation #12", "booking id 5", "order #34", "track order 34"
        if (preg_match('/\b(reservation|booking)\s*(?:id|no|number)?\s*[:#]?\s*(\d{1,9})\b/', $q, $m)) {
            return $this->reservation((int) $m[2], null);
        }
        if (preg_match('/\border\s*(?:(?:id|no|number|status)\s*[:#]?\s*|#\s*)(\d{1,9})\b/', $q, $m)
            || preg_match('/\border\s+(\d{1,9})$/', $q, $m)) {
            return $this->order((int) $m[1], null);
        }

        // Ordering food in words: "order 2 butter chicken and 1 mango lassi"
        if (preg_match('/\b(order|buy|add|want|get me|i ll have|give me|send me)\b/', $q)) {
            $picked = $this->parseFoodOrder($q);
            if ($picked) {
                return $this->addManyToCart($picked);
            }
        }
        if (preg_match('/^#?(\d{1,9})$/', $q, $m)) {
            return $this->reply(
                [self::text("Is #{$m[1]} an order or a reservation?")],
                [self::chip("📦 Order #{$m[1]}", 'order', ['id' => (int) $m[1]]),
                 self::chip("📅 Reservation #{$m[1]}", 'reservation', ['id' => (int) $m[1]])]
            );
        }

        if (preg_match('/\b(my|mera|meri)\s+(orders?|order history)\b|\border history\b|\b(track|where is)\b.*\border\b|\btrack\b/', $q)) {
            return $this->myOrders();
        }
        if (preg_match('/\b(my|mera|meri)\s+(reservations?|bookings?|tables?)\b/', $q)) {
            return $this->myReservations();
        }
        if (preg_match('/\b(book|reserve|reservation|booking)\b|\btable for\b|\bavailable tables?\b|\btable availability\b/', $q)) {
            return $this->bookForm($this->parseBookingHints($q));
        }
        if (preg_match('/\b(cart|basket)\b/', $q)) {
            return $this->cart();
        }
        if (preg_match('/\b(open|opening|close|closing|timing|timings|hours|time)\b/', $q) && !$this->findExactItem($q)) {
            return $this->hours();
        }
        if (preg_match('/\b(contact|phone|call|email|address|location|where are you|located|directions?)\b/', $q)) {
            return $this->contact();
        }
        if (preg_match('/\b(delivery|deliver|payment|pay|cod|cash on delivery|upi|card)\b/', $q)) {
            return $this->delivery();
        }

        // A dish named in the message wins over broader filters ("veg biryani", "garlic naan")
        if ($item = $this->findExactItem($q)) {
            return $this->itemDetail((int) $item['item_id']);
        }

        $vegFlag = null;
        if (preg_match('/\bnon[\s\-]?veg(etarian)?\b/', $q)) {
            $vegFlag = false;
        } elseif (preg_match('/\b(veg|vegetarian|veggie|pure veg)\b/', $q)) {
            $vegFlag = true;
        }
        if (preg_match('/\b(under|below|less than|within|upto|up to|max|budget)\s*(?:rs\.?|₹|inr)?\s*(\d{2,5})\b/', $q, $m)) {
            return $this->priceFilter((int) $m[2], $vegFlag);
        }
        if (preg_match('/\b(cheap|cheapest|budget|affordable|low price)\b/', $q)) {
            return $this->sortedByPrice('ASC');
        }
        if (preg_match('/\b(expensive|costliest|premium|most expensive)\b/', $q)) {
            return $this->sortedByPrice('DESC');
        }
        if ($vegFlag !== null) {
            return $this->vegFilter($vegFlag);
        }
        if (preg_match('/\b(popular|best|bestseller|best seller|recommend|recommended|suggest|special|famous|top|signature|must try)\b/', $q)) {
            return $this->popular();
        }
        if ($cat = $this->findCategory($q)) {
            return $this->categoryItems((int) $cat['category_id']);
        }
        if (preg_match('/\b(menu|categories|category|what do you have|dishes)\b/', $q)) {
            return $this->categories();
        }

        return $this->search($q, $raw);
    }

    /** Longest menu item name that appears in the message. */
    private function findExactItem($q)
    {
        $best = null;
        foreach ($this->menu() as $m) {
            $name = strtolower($m['item_name']);
            $name = preg_replace('/[^a-z0-9\s]/', ' ', $name);
            $name = trim(preg_replace('/\s+/', ' ', $name));
            if ($name !== '' && preg_match('/\b' . preg_quote($name, '/') . '\b/', $q)) {
                if (!$best || strlen($name) > strlen($best['_n'])) {
                    $best = $m + ['_n' => $name];
                }
            }
        }
        return $best;
    }

    private function findCategory($q)
    {
        $synonyms = [
            'starter' => 'starters', 'starters' => 'starters', 'appetizer' => 'starters', 'appetizers' => 'starters',
            'snack' => 'starters', 'snacks' => 'starters',
            'main course' => 'main course', 'mains' => 'main course', 'curry' => 'main course', 'curries' => 'main course',
            'dessert' => 'desserts', 'desserts' => 'desserts', 'sweet' => 'desserts', 'sweets' => 'desserts',
            'drink' => 'beverages', 'drinks' => 'beverages', 'beverage' => 'beverages', 'beverages' => 'beverages',
            'juice' => 'beverages', 'juices' => 'beverages', 'coffee' => 'beverages', 'tea' => 'beverages',
            'soup' => 'soups', 'soups' => 'soups',
            'bread' => 'breads', 'breads' => 'breads', 'naan' => 'breads', 'roti' => 'breads',
            'south indian' => 'south indian', 'dosa' => 'south indian', 'idli' => 'south indian',
            'pizza' => 'pizza', 'pizzas' => 'pizza', 'pasta' => 'pizza', 'italian' => 'pizza',
        ];
        $cats = $this->rows("SELECT category_id, category_name FROM categories");
        foreach ($cats as $c) {
            if (strpos($q, strtolower($c['category_name'])) !== false) {
                return $c;
            }
        }
        foreach ($synonyms as $word => $target) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/', $q)) {
                foreach ($cats as $c) {
                    if (strpos(strtolower($c['category_name']), $target) !== false) {
                        return $c;
                    }
                }
            }
        }
        return null;
    }

    /* ------------------------------------------------------------------
     * Conversation basics
     * ---------------------------------------------------------------- */

    private function welcome()
    {
        if (!$this->user) {
            return $this->reply([
                self::text("Hi there! 👋 I'm **Tasty Assistant**.\nI can show you dishes with photos and prices, help you book a table, and track orders or reservations by ID."),
                self::text('What are you helping today?'),
            ], $this->defaultChips());
        }

        $msgs = [self::text('Hi ' . $this->firstName() . "! 👋 Welcome back to Tasty Bites.")];

        $active = $this->rows(
            "SELECT order_id, order_status FROM orders
              WHERE user_id = ? AND order_status IN ('pending','preparing','ready')
              ORDER BY order_date DESC LIMIT 3",
            'i', [$this->user['id']]
        );
        $next = $this->row(
            "SELECT reservation_id, reservation_date, reservation_time, guests, status FROM reservations
              WHERE user_id = ? AND status <> 'cancelled'
                AND TIMESTAMP(reservation_date, reservation_time) >= NOW()
              ORDER BY reservation_date, reservation_time LIMIT 1",
            'i', [$this->user['id']]
        );

        $lines = [];
        foreach ($active as $o) {
            $lines[] = '📦 Order #' . $o['order_id'] . ' is **' . ucfirst($o['order_status']) . '**';
        }
        if ($next) {
            $lines[] = '📅 Next table: **' . date('D, d M', strtotime($next['reservation_date'])) . ' at '
                . date('h:i A', strtotime($next['reservation_time'])) . '** for ' . $next['guests'] . ' (#' . $next['reservation_id'] . ')';
        }
        $msgs[] = self::text($lines ? "Here's a quick update:\n" . implode("\n", $lines) : 'How can I help you today?');

        $chips = $this->defaultChips();
        if ($active) {
            array_unshift($chips, self::chip('Track order #' . $active[0]['order_id'], 'order', ['id' => (int) $active[0]['order_id']]));
        }
        return $this->reply($msgs, $chips);
    }

    private function help()
    {
        $lines = [
            '🍛 **Food details**: "butter chicken", "show desserts", "veg dishes under 200"',
            '🔥 **Suggestions**: "what\'s popular?"',
            '🍽️ **Book a table**: "book a table for 4 tomorrow at 8 pm"',
            '📅 **Reservation lookup**: "reservation #12"',
            '📦 **Order tracking**: "order #34" or "my orders"',
            '🕒 **Info**: opening hours, contact, delivery & payment',
        ];
        return $this->reply([self::text("Here's what I can do:\n" . implode("\n", $lines))], $this->defaultChips());
    }

    private function hours()
    {
        return $this->reply([[
            'type' => 'info',
            'title' => 'Opening Hours',
            'icon' => 'clock',
            'rows' => [
                ['icon' => 'calendar-day', 'label' => 'Mon – Fri', 'value' => '11:00 AM – 11:00 PM'],
                ['icon' => 'calendar-week', 'label' => 'Sat – Sun', 'value' => '10:00 AM – 12:00 AM'],
                ['icon' => 'truck-fast', 'label' => 'Delivery', 'value' => 'Until 10:30 PM daily'],
            ],
        ]], [self::chip('🍽️ Book a table', 'book_form'), self::chip('📞 Contact', 'contact')]);
    }

    private function contact()
    {
        return $this->reply([[
            'type' => 'info',
            'title' => 'Contact Tasty Bites',
            'icon' => 'location-dot',
            'rows' => [
                ['icon' => 'location-dot', 'label' => 'Address', 'value' => '123 Food Street, Ahmedabad, Gujarat'],
                ['icon' => 'phone', 'label' => 'Phone', 'value' => '+91 98765 43210'],
                ['icon' => 'envelope', 'label' => 'Email', 'value' => 'contact@tastybites.com'],
            ],
        ]], [self::chip('🕒 Opening hours', 'hours'), self::chip('🍽️ Book a table', 'book_form')]);
    }

    private function delivery()
    {
        return $this->reply([[
            'type' => 'info',
            'title' => 'Delivery & Payment',
            'icon' => 'truck-fast',
            'rows' => [
                ['icon' => 'truck-fast', 'label' => 'Delivery fee', 'value' => '₹40 below ₹300 · FREE above ₹300'],
                ['icon' => 'clock', 'label' => 'Delivery hours', 'value' => 'Until 10:30 PM daily'],
                ['icon' => 'wallet', 'label' => 'Payment', 'value' => 'Cash, Card or Online'],
            ],
        ]], [self::chip('🔥 Popular dishes', 'popular'), self::chip('🛒 My cart', 'cart')]);
    }

    /* ------------------------------------------------------------------
     * Menu
     * ---------------------------------------------------------------- */

    private function categories()
    {
        $cats = $this->rows(
            "SELECT c.category_id, c.category_name, COUNT(m.item_id) AS items
               FROM categories c
               LEFT JOIN menu_items m ON m.category_id = c.category_id AND m.availability = 'available'
              GROUP BY c.category_id, c.category_name
              ORDER BY c.category_name"
        );
        $chips = [];
        foreach ($cats as $c) {
            $chips[] = self::chip($c['category_name'] . ' (' . $c['items'] . ')', 'category', ['id' => (int) $c['category_id']]);
        }
        return $this->reply([self::text('Our menu has ' . count($cats) . ' categories. Pick one to see the dishes 👇')], $chips);
    }

    private function categoryItems($id)
    {
        $cat = $this->row("SELECT category_id, category_name FROM categories WHERE category_id = ?", 'i', [$id]);
        if (!$cat) {
            return $this->categories();
        }
        $items = $this->rows(
            "SELECT m.item_id, m.item_name, m.description, m.price, m.image, m.availability, c.category_name
               FROM menu_items m JOIN categories c ON c.category_id = m.category_id
              WHERE m.category_id = ? AND m.availability = 'available'
              ORDER BY m.price",
            'i', [$id]
        );
        if (!$items) {
            return $this->reply([self::text("There's nothing available in {$cat['category_name']} right now.")], [self::chip('📖 Other categories', 'categories')]);
        }
        return $this->reply([
            self::text("**{$cat['category_name']}**: " . count($items) . ' dishes. Tap one for full details.'),
            ['type' => 'items', 'items' => array_map([self::class, 'itemSummary'], $items)],
        ], [self::chip('📖 Other categories', 'categories'), self::chip('🔥 Popular dishes', 'popular')]);
    }

    private function popular()
    {
        $items = $this->rows(
            "SELECT m.item_id, m.item_name, m.description, m.price, m.image, m.availability, c.category_name,
                    COALESCE(SUM(oi.quantity), 0) AS sold
               FROM menu_items m
               JOIN categories c ON c.category_id = m.category_id
               LEFT JOIN order_items oi ON oi.item_id = m.item_id
              WHERE m.availability = 'available'
              GROUP BY m.item_id, m.item_name, m.description, m.price, m.image, m.availability, c.category_name
              ORDER BY sold DESC, m.price DESC
              LIMIT 8"
        );
        return $this->reply([
            self::text('🔥 Our guests love these right now:'),
            ['type' => 'items', 'items' => array_map([self::class, 'itemSummary'], $items)],
        ], [self::chipText('🥗 Veg dishes', 'veg dishes'), self::chipText('💰 Under ₹150', 'under 150'), self::chip('📖 Browse menu', 'categories')]);
    }

    private function priceFilter($max, $veg = null)
    {
        $items = $this->rows(
            "SELECT m.item_id, m.item_name, m.description, m.price, m.image, m.availability, c.category_name
               FROM menu_items m JOIN categories c ON c.category_id = m.category_id
              WHERE m.availability = 'available' AND m.price <= ?
              ORDER BY m.price DESC",
            'd', [$max]
        );
        if ($veg !== null) {
            $items = array_values(array_filter($items, function ($m) use ($veg) { return self::isNonVeg($m) !== $veg; }));
        }
        $items = array_slice($items, 0, 12);
        $label = $veg === null ? '' : ($veg ? ' veg' : ' non-veg');
        if (!$items) {
            return $this->reply([self::text("Nothing on the menu is under ₹{$max}, sorry! Our cheapest dishes:")] , [self::chipText('💰 Cheapest dishes', 'cheapest')]);
        }
        return $this->reply([
            self::text('💰 ' . count($items) . "{$label} dishes at ₹{$max} or less:"),
            ['type' => 'items', 'items' => array_map([self::class, 'itemSummary'], $items)],
        ], [self::chip('🔥 Popular dishes', 'popular')]);
    }

    private function sortedByPrice($dir)
    {
        $dir = $dir === 'DESC' ? 'DESC' : 'ASC';
        $items = $this->rows(
            "SELECT m.item_id, m.item_name, m.description, m.price, m.image, m.availability, c.category_name
               FROM menu_items m JOIN categories c ON c.category_id = m.category_id
              WHERE m.availability = 'available'
              ORDER BY m.price $dir LIMIT 8"
        );
        return $this->reply([
            self::text($dir === 'ASC' ? '💰 Our most affordable dishes:' : '👑 Our premium picks:'),
            ['type' => 'items', 'items' => array_map([self::class, 'itemSummary'], $items)],
        ], [self::chip('🔥 Popular dishes', 'popular')]);
    }

    private function vegFilter($veg)
    {
        $items = array_values(array_filter($this->menu(), function ($m) use ($veg) {
            return $m['availability'] === 'available' && self::isNonVeg($m) !== $veg;
        }));
        return $this->reply([
            self::text(($veg ? '🥗 Vegetarian' : '🍗 Non-veg') . ' dishes (' . count($items) . '):'),
            ['type' => 'items', 'items' => array_map([self::class, 'itemSummary'], array_slice($items, 0, 14))],
        ], [self::chipText($veg ? '🍗 Non-veg dishes' : '🥗 Veg dishes', $veg ? 'non veg dishes' : 'veg dishes'), self::chip('🔥 Popular', 'popular')]);
    }

    private function itemDetail($id)
    {
        $m = $this->row(
            "SELECT m.item_id, m.item_name, m.description, m.price, m.image, m.availability, m.category_id, c.category_name
               FROM menu_items m JOIN categories c ON c.category_id = m.category_id
              WHERE m.item_id = ?",
            'i', [$id]
        );
        if (!$m) {
            return $this->reply([self::text("I couldn't find that dish.")], [self::chip('📖 Browse menu', 'categories')]);
        }

        $sold = $this->row("SELECT COALESCE(SUM(quantity), 0) AS sold FROM order_items WHERE item_id = ?", 'i', [$id]);

        // "Goes well with": dishes most often ordered together with this one.
        $pairs = $this->rows(
            "SELECT b.item_id, mi.item_name, COUNT(*) AS together
               FROM order_items a
               JOIN order_items b ON b.order_id = a.order_id AND b.item_id <> a.item_id
               JOIN menu_items mi ON mi.item_id = b.item_id AND mi.availability = 'available'
              WHERE a.item_id = ?
              GROUP BY b.item_id, mi.item_name
              ORDER BY together DESC LIMIT 3",
            'i', [$id]
        );
        if (count($pairs) < 3) {
            $taken = array_map('intval', array_column($pairs, 'item_id'));
            foreach ($this->rows(
                "SELECT item_id, item_name FROM menu_items
                  WHERE category_id = ? AND item_id <> ? AND availability = 'available'
                  ORDER BY price DESC LIMIT 6",
                'ii', [(int) $m['category_id'], $id]
            ) as $extra) {
                if (count($pairs) >= 3) {
                    break;
                }
                if (!in_array((int) $extra['item_id'], $taken, true)) {
                    $pairs[] = $extra;
                    $taken[] = (int) $extra['item_id'];
                }
            }
        }

        $chips = [];
        foreach ($pairs as $pr) {
            $chips[] = self::chip('🍴 ' . $pr['item_name'], 'item', ['id' => (int) $pr['item_id']]);
        }
        $chips[] = self::chip('More ' . $m['category_name'], 'category', ['id' => (int) $m['category_id']]);

        return $this->reply([[
            'type' => 'item',
            'item' => [
                'id' => (int) $m['item_id'],
                'name' => $m['item_name'],
                'description' => $m['description'] ?: 'Freshly prepared by our chefs.',
                'price' => self::money($m['price']),
                'image' => self::image($m['image']),
                'category' => $m['category_name'],
                'category_id' => (int) $m['category_id'],
                'available' => $m['availability'] === 'available',
                'veg' => !self::isNonVeg($m),
                'sold' => (int) ($sold['sold'] ?? 0),
                'can_order' => (bool) $this->user,
            ],
        ]], $chips);
    }

    private function search($q, $raw)
    {
        $tokens = array_values(array_filter(explode(' ', preg_replace('/[^a-z0-9\s]/', ' ', $q)), function ($t) {
            return strlen($t) >= 3 && !in_array($t, self::STOPWORDS, true) && !ctype_digit($t);
        }));

        if ($tokens) {
            $scored = [];
            foreach ($this->menu() as $m) {
                $nameWords = preg_split('/\s+/', strtolower($m['item_name']));
                $desc = strtolower((string) $m['description']);
                $cat = strtolower($m['category_name']);
                $score = 0;
                foreach ($tokens as $t) {
                    $stem = rtrim($t, 's');
                    foreach ($nameWords as $w) {
                        if ($w === $t || $w === $stem || rtrim($w, 's') === $stem) {
                            $score += 5;
                        } elseif (strlen($t) >= 4 && (strpos($w, $stem) === 0 || levenshtein($w, $t) <= 1)) {
                            $score += 3; // prefix or a one-letter typo ("biriyani", "panner")
                        } elseif (strlen($t) >= 6 && levenshtein($w, $t) <= 2) {
                            $score += 2;
                        }
                    }
                    if (strpos($desc, $stem) !== false) {
                        $score += 2;
                    }
                    if (strpos($cat, $stem) !== false) {
                        $score += 1;
                    }
                }
                if ($score > 0) {
                    $scored[] = ['score' => $score, 'm' => $m];
                }
            }
            usort($scored, function ($a, $b) { return $b['score'] <=> $a['score']; });

            if ($scored) {
                $top = $scored[0]['score'];
                $second = isset($scored[1]) ? $scored[1]['score'] : 0;
                if ($top >= 5 && $top > $second) {
                    return $this->itemDetail((int) $scored[0]['m']['item_id']);
                }
                $items = array_map(function ($s) { return self::itemSummary($s['m']); }, array_slice($scored, 0, 8));
                return $this->reply([
                    self::text('Here is what I found for "' . mb_substr($raw, 0, 40) . '". Tap a dish for details:'),
                    ['type' => 'items', 'items' => $items],
                ], [self::chip('📖 Browse menu', 'categories')]);
            }
        }

        return $this->reply(
            [self::text("Sorry, I didn't quite get that 🤔\nTry a dish name like \"paneer tikka\", or ask about a booking or an order ID.")],
            $this->defaultChips()
        );
    }

    /* ------------------------------------------------------------------
     * Cart
     * ---------------------------------------------------------------- */

    private function cart()
    {
        if (!$this->user) {
            return $this->reply([$this->loginCard('Log in to add dishes to your cart and place orders.')], [self::chip('🔥 Popular dishes', 'popular')]);
        }
        $cart = $_SESSION['cart'] ?? [];
        if (!$cart) {
            return $this->reply([self::text('Your cart is empty. Let me show you something tasty 😋')], [self::chip('🔥 Popular dishes', 'popular'), self::chip('📖 Browse menu', 'categories')]);
        }
        $items = [];
        $subtotal = 0;
        foreach ($cart as $c) {
            $line = $c['price'] * $c['quantity'];
            $subtotal += $line;
            $items[] = ['name' => $c['item_name'], 'qty' => (int) $c['quantity'], 'price' => self::money($line), 'image' => self::image($c['image'])];
        }
        $fee = $subtotal > 0 && $subtotal < 300 ? 40 : 0;
        return $this->reply([[
            'type' => 'cart',
            'items' => $items,
            'subtotal' => self::money($subtotal),
            'delivery' => $fee ? self::money($fee) : 'FREE',
            'total' => self::money($subtotal + $fee),
        ]], [self::chip('✅ Checkout', 'checkout'), self::chipLink('🛒 Open cart page', 'cart.php'), self::chip('🔥 Add more', 'popular')]);
    }

    private function addToCart($id, $qty = 1)
    {
        if (!$this->user) {
            return $this->reply([$this->loginCard('Please log in to add dishes to your cart.')]);
        }
        $item = $this->row("SELECT item_id, item_name, price, image FROM menu_items WHERE item_id = ? AND availability = 'available'", 'i', [$id]);
        if (!$item) {
            return $this->reply([self::text('Sorry, that dish is not available right now.')], [self::chip('🔥 Popular dishes', 'popular')]);
        }
        if (!isset($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        if (isset($_SESSION['cart'][$id])) {
            if ($_SESSION['cart'][$id]['quantity'] >= CART_MAX_QTY) {
                return $this->reply([self::text('You already have the maximum (' . CART_MAX_QTY . ") of {$item['item_name']} in your cart.")], [self::chip('✅ Checkout', 'checkout')]);
            }
            $_SESSION['cart'][$id]['quantity'] = min(CART_MAX_QTY, $_SESSION['cart'][$id]['quantity'] + max(1, $qty));
        } else {
            $_SESSION['cart'][$id] = [
                'item_id' => $item['item_id'],
                'item_name' => $item['item_name'],
                'price' => $item['price'],
                'image' => $item['image'],
                'quantity' => min(CART_MAX_QTY, max(1, $qty)),
            ];
        }
        $qty = $_SESSION['cart'][$id]['quantity'];
        return $this->reply(
            [self::text("✅ Added **{$item['item_name']}** to your cart (qty {$qty}).")],
            [self::chip('✅ Checkout', 'checkout'), self::chip('🛒 View cart', 'cart'), self::chip('🔥 Add more', 'popular')]
        );
    }

    /* ------------------------------------------------------------------
     * Reservations
     * ---------------------------------------------------------------- */

    /** Picks up "for 4", "tomorrow", "friday", "at 8 pm" from a booking request. */
    private function parseBookingHints($q)
    {
        $hints = [];
        if (preg_match('/\b(\d{1,2})\s*(people|persons|person|guests|guest|pax|members|of us)\b|\bfor\s+(\d{1,2})\b(?!\s*(am|pm|:))/', $q, $m)) {
            $hints['guests'] = (int) ($m[1] !== '' ? $m[1] : $m[3]);
        }
        if (strpos($q, 'day after tomorrow') !== false) {
            $hints['date'] = date('Y-m-d', strtotime('+2 days'));
        } elseif (strpos($q, 'tomorrow') !== false) {
            $hints['date'] = date('Y-m-d', strtotime('+1 day'));
        } elseif (strpos($q, 'today') !== false || strpos($q, 'tonight') !== false) {
            $hints['date'] = date('Y-m-d');
        } elseif (preg_match('/\b(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/', $q, $m)) {
            $hints['date'] = date('Y-m-d', strtotime('next ' . $m[1]));
        } elseif (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](\d{2,4}))?\b/', $q, $m)) {
            $y = isset($m[3]) && $m[3] !== '' ? (strlen($m[3]) === 2 ? '20' . $m[3] : $m[3]) : date('Y');
            if (checkdate((int) $m[2], (int) $m[1], (int) $y)) {
                $hints['date'] = sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]);
            }
        }
        if (preg_match('/\b(\d{1,2})(?::(\d{2}))?\s*(am|pm)\b/', $q, $m)) {
            $h = (int) $m[1] % 12 + ($m[3] === 'pm' ? 12 : 0);
            $hints['time'] = sprintf('%02d:%02d', $h, isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0);
        } elseif (preg_match('/\b([01]?\d|2[0-3]):([0-5]\d)\b/', $q, $m)) {
            $hints['time'] = sprintf('%02d:%02d', $m[1], $m[2]);
        }
        return $hints;
    }

    private function bookForm($hints)
    {
        if (!$this->user) {
            return $this->reply(
                [self::text('I can book a table for you in seconds! 🍽️'),
                 $this->loginCard('Reservations are linked to your account, so please log in or create a free account first.')],
                [self::chip('🕒 Opening hours', 'hours')]
            );
        }

        $slots = $this->timeSlots();
        $time = (string) ($hints['time'] ?? '');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $time = '';
        }
        if ($time !== '') {
            // Snap to the nearest half-hour slot
            $mins = (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
            $mins = (int) (round($mins / 30) * 30);
            $time = sprintf('%02d:%02d', intdiv($mins, 60) % 24, $mins % 60);
            if (!in_array($time, array_column($slots, 'value'), true)) {
                $time = '';
            }
        }
        $date = (string) ($hints['date'] ?? '');
        $dObj = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$dObj || $dObj->format('Y-m-d') !== $date) {
            $date = '';
        }
        if ($date !== '' && ($date < date('Y-m-d') || $date > date('Y-m-d', strtotime('+' . self::BOOKING_DAYS_AHEAD . ' days')))) {
            $date = '';
        }
        $max = $this->maxCapacity();
        $guests = max(1, min($max, (int) ($hints['guests'] ?? 2)));

        return $this->reply([
            self::text('Great, let\'s find you a table! Choose a date, time and number of guests 👇'),
            [
                'type' => 'form',
                'form' => 'booking',
                'min_date' => date('Y-m-d'),
                'max_date' => date('Y-m-d', strtotime('+' . self::BOOKING_DAYS_AHEAD . ' days')),
                'date' => $date ?: date('Y-m-d', strtotime(date('H') >= 21 ? '+1 day' : 'today')),
                'time' => $time,
                'guests' => $guests,
                'max_guests' => $max,
                'slots' => $slots,
            ],
        ]);
    }

    /** First free table for the party size, at least 2 hours away from other bookings on it. */
    private function freeTable($date, $time, $guests)
    {
        return $this->row(
            "SELECT t.table_id, t.table_number, t.capacity
               FROM restaurant_tables t
              WHERE t.status = 'available' AND t.capacity >= ?
                AND NOT EXISTS (
                    SELECT 1 FROM reservations r
                     WHERE r.table_id = t.table_id
                       AND r.reservation_date = ?
                       AND r.status <> 'cancelled'
                       AND ABS(TIME_TO_SEC(TIMEDIFF(r.reservation_time, ?))) < 7200
                )
              ORDER BY t.capacity, t.table_number
              LIMIT 1",
            'iss', [$guests, $date, $time . ':00']
        );
    }

    private function book($p)
    {
        if (!$this->user) {
            return $this->bookForm([]);
        }
        $date = (string) ($p['date'] ?? '');
        $time = (string) ($p['time'] ?? '');
        $guests = (int) ($p['guests'] ?? 0);
        $max = $this->maxCapacity();

        $d = DateTime::createFromFormat('!Y-m-d', $date);
        $errors = [];
        if (!$d || $d->format('Y-m-d') !== $date) {
            $errors[] = 'Please pick a valid date.';
        } elseif ($date < date('Y-m-d') || $date > date('Y-m-d', strtotime('+' . self::BOOKING_DAYS_AHEAD . ' days'))) {
            $errors[] = 'Bookings are open for the next ' . self::BOOKING_DAYS_AHEAD . ' days.';
        }
        if (!in_array($time, array_column($this->timeSlots(), 'value'), true)) {
            $errors[] = 'Please pick a time between 11:00 AM and 10:00 PM.';
        } elseif ($date === date('Y-m-d') && strtotime($date . ' ' . $time) < time() + 1800) {
            $errors[] = 'That time has already passed (or is too soon). Please pick a later slot.';
        }
        if ($guests < 1 || $guests > $max) {
            $errors[] = "We can seat 1 to {$max} guests per table.";
        }
        if ($errors) {
            return $this->reply([self::text('⚠️ ' . implode("\n", $errors))], [self::chip('Try again', 'book_form', ['date' => $date, 'guests' => $guests])]);
        }

        $dup = $this->row(
            "SELECT reservation_id FROM reservations
              WHERE user_id = ? AND reservation_date = ? AND reservation_time = ? AND status <> 'cancelled'",
            'iss', [$this->user['id'], $date, $time . ':00']
        );
        if ($dup) {
            return $this->reservation((int) $dup['reservation_id'], null, 'You already have a booking at that time:');
        }

        $table = $this->freeTable($date, $time, $guests);
        if (!$table) {
            // Suggest the nearest slots that do have a table
            $alts = [];
            foreach ($this->timeSlots() as $s) {
                if ($date === date('Y-m-d') && strtotime($date . ' ' . $s['value']) < time() + 1800) {
                    continue;
                }
                if ($s['value'] !== $time && $this->freeTable($date, $s['value'], $guests)) {
                    $alts[] = $s;
                }
            }
            usort($alts, function ($a, $b) use ($time) {
                return abs(strtotime($a['value']) - strtotime($time)) <=> abs(strtotime($b['value']) - strtotime($time));
            });
            $chips = [];
            foreach (array_slice($alts, 0, 4) as $s) {
                $chips[] = self::chip('⏰ ' . $s['label'], 'book', ['date' => $date, 'time' => $s['value'], 'guests' => $guests]);
            }
            $chips[] = self::chip('📅 Pick another date', 'book_form', ['guests' => $guests]);
            $msg = '😕 No table for ' . $guests . ' is free at ' . date('h:i A', strtotime($time)) . ' on ' . date('D, d M', strtotime($date)) . '.';
            return $this->reply([self::text($msg . ($alts ? "\nThese times are available:" : "\nThat day is fully booked. Try another date."))], $chips);
        }

        $stmt = $this->conn->prepare("INSERT INTO reservations (user_id, table_id, reservation_date, reservation_time, guests) VALUES (?, ?, ?, ?, ?)");
        $timeFull = $time . ':00';
        $stmt->bind_param('iissi', $this->user['id'], $table['table_id'], $date, $timeFull, $guests);
        if (!$stmt->execute()) {
            $stmt->close();
            return $this->reply([self::text('Something went wrong while booking. Please try again.')]);
        }
        $id = $stmt->insert_id;
        $stmt->close();

        return $this->reservation($id, null, "🎉 Table booked! We'll confirm it shortly. Save your reservation ID:");
    }

    private function reservation($id, $phone, $intro = null)
    {
        if ($id <= 0) {
            return $this->reply([self::text('Please share your reservation ID, e.g. "reservation #12".')]);
        }

        $sql = "SELECT r.reservation_id, r.reservation_date, r.reservation_time, r.guests, r.status, r.created_at,
                       t.table_number, t.capacity, u.full_name
                  FROM reservations r
                  JOIN restaurant_tables t ON t.table_id = r.table_id
                  JOIN users u ON u.user_id = r.user_id
                 WHERE r.reservation_id = ?";

        if ($this->isAdmin()) {
            $r = $this->row($sql, 'i', [$id]);
        } elseif ($this->user) {
            $r = $this->row($sql . ' AND r.user_id = ?', 'ii', [$id, $this->user['id']]);
            if (!$r) {
                return $this->reply([self::text("I couldn't find reservation #{$id} on your account.")], [self::chip('📅 My reservations', 'my_reservations'), self::chip('🍽️ Book a table', 'book_form')]);
            }
        } else {
            if ($phone === null || $phone === '') {
                return $this->reply([
                    self::text("To keep bookings private, please confirm the phone number registered with reservation #{$id}."),
                    ['type' => 'form', 'form' => 'verify', 'kind' => 'reservation', 'id' => $id],
                ], [self::chipLink('🔐 Login instead', 'login.php')]);
            }
            if (!$this->verifyAttemptAllowed()) {
                return $this->reply([self::text('Too many attempts. Please wait 15 minutes or log in to view your reservations.')], [self::chipLink('🔐 Login', 'login.php')]);
            }
            $r = $this->row($sql . ' AND u.phone = ?', 'is', [$id, self::digits($phone)]);
            if (!$r) {
                return $this->reply([self::text("That reservation ID and phone number don't match our records.")], [self::chip('Try again', 'reservation', ['id' => $id]), self::chipLink('🔐 Login', 'login.php')]);
            }
        }

        if (!$r) {
            return $this->reply([self::text("Reservation #{$id} doesn't exist.")]);
        }

        $msgs = [];
        if ($intro) {
            $msgs[] = self::text($intro);
        }
        $msgs[] = [
            'type' => 'reservation',
            'res' => [
                'id' => (int) $r['reservation_id'],
                'day' => date('d', strtotime($r['reservation_date'])),
                'month' => date('M', strtotime($r['reservation_date'])),
                'date' => date('l, d M Y', strtotime($r['reservation_date'])),
                'time' => date('h:i A', strtotime($r['reservation_time'])),
                'guests' => (int) $r['guests'],
                'table' => (int) $r['table_number'],
                'capacity' => (int) $r['capacity'],
                'status' => $r['status'],
                'name' => $this->isAdmin() ? $r['full_name'] : null,
                'upcoming' => strtotime($r['reservation_date'] . ' ' . $r['reservation_time']) >= time(),
            ],
        ];
        $chips = $this->user ? [self::chip('📅 My reservations', 'my_reservations'), self::chip('🍽️ Book another', 'book_form')] : [self::chip('🔥 Popular dishes', 'popular')];
        return $this->reply($msgs, $chips);
    }

    private function myReservations()
    {
        if (!$this->user) {
            return $this->reply([
                self::text('You can look up a booking by its ID, e.g. "reservation #12", or log in to see all of them.'),
                $this->loginCard('Log in to see all your reservations.'),
            ]);
        }
        $rows = $this->rows(
            "SELECT r.reservation_id, r.reservation_date, r.reservation_time, r.guests, r.status, t.table_number
               FROM reservations r JOIN restaurant_tables t ON t.table_id = r.table_id
              WHERE r.user_id = ?
              ORDER BY (TIMESTAMP(r.reservation_date, r.reservation_time) >= NOW()) DESC,
                       r.reservation_date DESC, r.reservation_time DESC
              LIMIT 6",
            'i', [$this->user['id']]
        );
        if (!$rows) {
            return $this->reply([self::text("You don't have any reservations yet.")], [self::chip('🍽️ Book a table', 'book_form')]);
        }
        $list = array_map(function ($r) {
            return [
                'id' => (int) $r['reservation_id'],
                'title' => date('D, d M Y', strtotime($r['reservation_date'])) . ' · ' . date('h:i A', strtotime($r['reservation_time'])),
                'sub' => $r['guests'] . ' guests · Table ' . $r['table_number'],
                'status' => $r['status'],
            ];
        }, $rows);
        return $this->reply([
            self::text('Your reservations (latest first). Tap one for details:'),
            ['type' => 'list', 'kind' => 'reservation', 'rows' => $list],
        ], [self::chip('🍽️ Book a table', 'book_form')]);
    }

    /* ------------------------------------------------------------------
     * Orders
     * ---------------------------------------------------------------- */

    private function order($id, $phone)
    {
        if ($id <= 0) {
            return $this->reply([self::text('Please share your order ID, e.g. "order #34".')]);
        }

        $sql = "SELECT o.order_id, o.user_id, o.order_date, o.total_amount, o.order_status, o.payment_status,
                       o.payment_method, u.full_name
                  FROM orders o JOIN users u ON u.user_id = o.user_id
                 WHERE o.order_id = ?";

        if ($this->isAdmin()) {
            $o = $this->row($sql, 'i', [$id]);
        } elseif ($this->user) {
            $o = $this->row($sql . ' AND o.user_id = ?', 'ii', [$id, $this->user['id']]);
            if (!$o) {
                return $this->reply([self::text("I couldn't find order #{$id} on your account.")], [self::chip('🧾 My orders', 'my_orders')]);
            }
        } else {
            if ($phone === null || $phone === '') {
                return $this->reply([
                    self::text("To protect your order details, please confirm the phone number registered with order #{$id}."),
                    ['type' => 'form', 'form' => 'verify', 'kind' => 'order', 'id' => $id],
                ], [self::chipLink('🔐 Login instead', 'login.php')]);
            }
            if (!$this->verifyAttemptAllowed()) {
                return $this->reply([self::text('Too many attempts. Please wait 15 minutes or log in to track your orders.')], [self::chipLink('🔐 Login', 'login.php')]);
            }
            $o = $this->row($sql . ' AND u.phone = ?', 'is', [$id, self::digits($phone)]);
            if (!$o) {
                return $this->reply([self::text("That order ID and phone number don't match our records.")], [self::chip('Try again', 'order', ['id' => $id]), self::chipLink('🔐 Login', 'login.php')]);
            }
        }

        if (!$o) {
            return $this->reply([self::text("Order #{$id} doesn't exist.")]);
        }

        $items = $this->rows(
            "SELECT mi.item_id, mi.item_name, mi.image, oi.quantity, oi.price
               FROM order_items oi JOIN menu_items mi ON mi.item_id = oi.item_id
              WHERE oi.order_id = ?",
            'i', [$id]
        );

        $card = [
            'type' => 'order',
            'order' => [
                'id' => (int) $o['order_id'],
                'date' => date('d M Y, h:i A', strtotime($o['order_date'])),
                'status' => $o['order_status'],
                'payment_status' => $o['payment_status'],
                'payment_method' => ucfirst($o['payment_method']),
                'total' => self::money($o['total_amount']),
                'name' => $this->isAdmin() ? $o['full_name'] : null,
                'items' => array_map(function ($it) {
                    return [
                        'id' => (int) $it['item_id'],
                        'name' => $it['item_name'],
                        'qty' => (int) $it['quantity'],
                        'price' => self::money($it['price'] * $it['quantity']),
                        'image' => self::image($it['image']),
                    ];
                }, $items),
                'link' => ($this->user && (int) $o['user_id'] === $this->user['id']) ? 'order_success.php?order_id=' . (int) $o['order_id'] : null,
            ],
        ];
        $chips = $this->user ? [self::chip('🧾 My orders', 'my_orders'), self::chip('🔥 Order again', 'popular')] : [self::chip('🔥 Popular dishes', 'popular')];
        return $this->reply([$card], $chips);
    }

    private function myOrders()
    {
        if (!$this->user) {
            return $this->reply([
                self::text('Tell me your order ID (e.g. "order #34") and I\'ll look it up, or log in to see your order history.'),
                $this->loginCard('Log in to see all your orders.'),
            ]);
        }
        $rows = $this->rows(
            "SELECT o.order_id, o.order_date, o.total_amount, o.order_status, COALESCE(SUM(oi.quantity), 0) AS qty
               FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.order_id
              WHERE o.user_id = ?
              GROUP BY o.order_id, o.order_date, o.total_amount, o.order_status
              ORDER BY o.order_date DESC
              LIMIT 6",
            'i', [$this->user['id']]
        );
        if (!$rows) {
            return $this->reply([self::text("You haven't placed any orders yet. Let's fix that 😋")], [self::chip('🔥 Popular dishes', 'popular')]);
        }
        $list = array_map(function ($o) {
            return [
                'id' => (int) $o['order_id'],
                'title' => 'Order #' . $o['order_id'] . ' · ' . self::money($o['total_amount']),
                'sub' => date('d M Y, h:i A', strtotime($o['order_date'])) . ' · ' . $o['qty'] . ' items',
                'status' => $o['order_status'],
            ];
        }, $rows);
        return $this->reply([
            self::text('Your recent orders. Tap one to track it:'),
            ['type' => 'list', 'kind' => 'order', 'rows' => $list],
        ], [self::chipLink('All orders', 'my_orders.php'), self::chip('🔥 Order again', 'popular')]);
    }

    /* ------------------------------------------------------------------
     * Ordering from chat: parse -> checkout review -> confirm -> place
     * ---------------------------------------------------------------- */

    /** Splits "2 butter chicken and 1 mango lassi" into [item_id => qty]. */
    private function parseFoodOrder($q)
    {
        $picked = [];
        $parts = preg_split('/\s*(?:,|\band\b|&|\+|\bplus\b)\s*/', $q);
        foreach ($parts as $part) {
            $item = $this->findExactItem($part);
            if (!$item) {
                continue;
            }
            $qty = 1;
            $rest = str_replace($item['_n'], ' ', $part);
            if (preg_match('/\b(\d{1,2})\s*(?:x|qty|plates?|pcs|pieces|portions?)?\b/', $rest, $m)) {
                $qty = (int) $m[1];
            } elseif (preg_match('/\b(one|two|three|four|five)\b/', $rest, $m)) {
                $qty = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5][$m[1]];
            }
            $id = (int) $item['item_id'];
            $picked[$id] = min(CART_MAX_QTY, max(1, ($picked[$id] ?? 0) + $qty));
        }
        return $picked;
    }

    private function addManyToCart($picked)
    {
        if (!$this->user) {
            return $this->reply([self::text('Sounds delicious! 😋'), $this->loginCard('Please log in so I can place the order on your account.')]);
        }
        $added = [];
        $skipped = [];
        foreach ($picked as $id => $qty) {
            $item = $this->row("SELECT item_id, item_name, price, image FROM menu_items WHERE item_id = ? AND availability = 'available'", 'i', [$id]);
            if (!$item) {
                $skipped[] = $id;
                continue;
            }
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            $current = isset($_SESSION['cart'][$id]) ? (int) $_SESSION['cart'][$id]['quantity'] : 0;
            $_SESSION['cart'][$id] = [
                'item_id' => $item['item_id'],
                'item_name' => $item['item_name'],
                'price' => $item['price'],
                'image' => $item['image'],
                'quantity' => min(CART_MAX_QTY, $current + $qty),
            ];
            $added[] = $qty . '× ' . $item['item_name'];
        }
        $msgs = [];
        if ($added) {
            $msgs[] = self::text('✅ Added **' . implode(', ', $added) . "** to your cart. Here's your order summary 👇");
        }
        if ($skipped) {
            $msgs[] = self::text('Some dishes are not available right now, so I skipped them.');
        }
        $checkout = $this->checkout();
        $checkout['messages'] = array_merge($msgs, $checkout['messages']);
        return $checkout;
    }

    /**
     * Re-reads every cart line from the database (fresh price + availability).
     * Unavailable dishes are dropped from the cart.
     */
    private function cartLines()
    {
        $cart = $_SESSION['cart'] ?? [];
        if (!$cart) {
            return [[], []];
        }
        $ids = array_map('intval', array_keys($cart));
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->rows(
            "SELECT item_id, item_name, price, image, availability FROM menu_items WHERE item_id IN ($marks)",
            str_repeat('i', count($ids)), $ids
        );
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int) $r['item_id']] = $r;
        }
        $lines = [];
        $removed = [];
        foreach ($cart as $id => $c) {
            $id = (int) $id;
            $db = $byId[$id] ?? null;
            if (!$db || $db['availability'] !== 'available') {
                $removed[] = $c['item_name'];
                unset($_SESSION['cart'][$id]);
                continue;
            }
            $qty = max(1, min(CART_MAX_QTY, (int) $c['quantity']));
            $_SESSION['cart'][$id]['price'] = $db['price'];   // keep session in sync with the menu
            $_SESSION['cart'][$id]['quantity'] = $qty;
            $lines[] = [
                'id' => $id,
                'name' => $db['item_name'],
                'qty' => $qty,
                'unit' => (float) $db['price'],
                'image' => $db['image'],
            ];
        }
        return [$lines, $removed];
    }

    private static function totals($lines)
    {
        $subtotal = 0;
        foreach ($lines as $l) {
            $subtotal += $l['unit'] * $l['qty'];
        }
        $fee = $subtotal > 0 && $subtotal < 300 ? 40 : 0;
        return [$subtotal, $fee, $subtotal + $fee];
    }

    private static function cartSignature($lines)
    {
        $parts = [];
        foreach ($lines as $l) {
            $parts[] = $l['id'] . 'x' . $l['qty'] . '@' . number_format($l['unit'], 2, '.', '');
        }
        sort($parts);
        return hash('sha256', implode('|', $parts));
    }

    private static function paymentOptions()
    {
        return [
            ['value' => 'cash', 'label' => 'Cash on Delivery', 'icon' => 'money-bill-wave', 'note' => 'Pay in cash when your food arrives.'],
            ['value' => 'card', 'label' => 'Card', 'icon' => 'credit-card', 'note' => 'Pay by debit/credit card on our card machine at delivery.'],
            ['value' => 'online', 'label' => 'UPI / Online', 'icon' => 'mobile-screen-button', 'note' => 'Pay with any UPI app (GPay, PhonePe, Paytm) at delivery.'],
        ];
    }

    private function checkout($notice = null)
    {
        if (!$this->user) {
            return $this->reply([$this->loginCard('Log in to place an order. Your cart and delivery address are linked to your account.')], [self::chip('🔥 Popular dishes', 'popular')]);
        }
        list($lines, $removed) = $this->cartLines();
        $msgs = [];
        if ($notice) {
            $msgs[] = self::text($notice);
        }
        if ($removed) {
            $msgs[] = self::text('⚠️ Removed unavailable dishes: ' . implode(', ', $removed) . '.');
        }
        if (!$lines) {
            unset($_SESSION['assistant_checkout']);
            $msgs[] = self::text("Your cart is empty. Tell me what you'd like, e.g. **\"order 2 butter naan\"** 😋");
            return $this->reply($msgs, [self::chip('🔥 Popular dishes', 'popular'), self::chip('📖 Browse menu', 'categories')]);
        }

        list($subtotal, $fee, $total) = self::totals($lines);
        $nonce = bin2hex(random_bytes(12));
        $_SESSION['assistant_checkout'] = ['nonce' => $nonce, 'sig' => self::cartSignature($lines), 'at' => time()];

        $u = $this->row("SELECT address, phone FROM users WHERE user_id = ?", 'i', [$this->user['id']]);

        $msgs[] = [
            'type' => 'checkout',
            'nonce' => $nonce,
            'items' => array_map(function ($l) {
                return [
                    'id' => $l['id'],
                    'name' => $l['name'],
                    'qty' => $l['qty'],
                    'unit' => self::money($l['unit']),
                    'price' => self::money($l['unit'] * $l['qty']),
                    'image' => self::image($l['image']),
                ];
            }, $lines),
            'max_qty' => CART_MAX_QTY,
            'subtotal' => self::money($subtotal),
            'delivery' => $fee ? self::money($fee) : 'FREE',
            'delivery_hint' => $fee ? 'Add ' . self::money(300 - $subtotal) . ' more for free delivery' : 'You unlocked free delivery 🎉',
            'total' => self::money($total),
            'address' => $u && trim((string) $u['address']) !== '' ? $u['address'] : null,
            'phone' => $u ? $u['phone'] : null,
            'payments' => self::paymentOptions(),
        ];
        return $this->reply($msgs);
    }

    private function cartUpdate($id, $qty)
    {
        if (!$this->user) {
            return $this->checkout();
        }
        if (isset($_SESSION['cart'][$id])) {
            if ($qty <= 0) {
                unset($_SESSION['cart'][$id]);
            } else {
                $_SESSION['cart'][$id]['quantity'] = min(CART_MAX_QTY, $qty);
            }
        }
        return $this->checkout();
    }

    private function placeOrder($payment, $nonce)
    {
        if (!$this->user) {
            return $this->checkout();
        }
        $options = array_column(self::paymentOptions(), 'label', 'value');
        if (!isset($options[$payment])) {
            return $this->reply([self::text('Please choose a payment method: Cash, Card or UPI.')]);
        }

        list($lines, $removed) = $this->cartLines();
        if ($removed) {
            return $this->checkout('⚠️ ' . implode(', ', $removed) . ' just became unavailable, so I removed it from your order.' . ($lines ? ' Please review:' : ''));
        }
        if (!$lines) {
            return $this->checkout();
        }
        $pending = $_SESSION['assistant_checkout'] ?? null;
        if (!$pending || $nonce === '' || !hash_equals($pending['nonce'], $nonce)
            || !hash_equals($pending['sig'], self::cartSignature($lines))) {
            return $this->checkout('🔄 Your cart or prices changed since that summary. Please review the updated order:');
        }

        list($subtotal, $fee, $total) = self::totals($lines);

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("INSERT INTO orders (user_id, total_amount, payment_method) VALUES (?, ?, ?)");
            $stmt->bind_param('ids', $this->user['id'], $total, $payment);
            $stmt->execute();
            $orderId = (int) $this->conn->insert_id;
            $stmt->close();

            $stmt = $this->conn->prepare("INSERT INTO order_items (order_id, item_id, quantity, price) VALUES (?, ?, ?, ?)");
            foreach ($lines as $l) {
                $stmt->bind_param('iiid', $orderId, $l['id'], $l['qty'], $l['unit']);
                $stmt->execute();
            }
            $stmt->close();
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Assistant order failed: ' . $e->getMessage());
            return $this->reply([self::text('Sorry, I could not place your order. Nothing was charged. Please try again.')], [self::chip('Try again', 'checkout')]);
        }

        unset($_SESSION['cart'], $_SESSION['assistant_checkout']);

        $o = $this->row("SELECT order_date, order_status, payment_status FROM orders WHERE order_id = ?", 'i', [$orderId]);
        $u = $this->row("SELECT address FROM users WHERE user_id = ?", 'i', [$this->user['id']]);
        $count = array_sum(array_column($lines, 'qty'));

        return $this->reply([
            [
                'type' => 'receipt',
                'order' => [
                    'id' => $orderId,
                    'date' => date('d M Y, h:i A', strtotime($o['order_date'] ?? 'now')),
                    'status' => $o['order_status'] ?? 'pending',
                    'payment_label' => $options[$payment],
                    'payment_status' => $o['payment_status'] ?? 'unpaid',
                    'items' => array_map(function ($l) {
                        return [
                            'id' => $l['id'],
                            'name' => $l['name'],
                            'qty' => $l['qty'],
                            'price' => self::money($l['unit'] * $l['qty']),
                            'image' => self::image($l['image']),
                        ];
                    }, $lines),
                    'count' => $count,
                    'subtotal' => self::money($subtotal),
                    'delivery' => $fee ? self::money($fee) : 'FREE',
                    'total' => self::money($total),
                    'address' => $u && trim((string) $u['address']) !== '' ? $u['address'] : null,
                    'eta' => '30–40 min',
                    'link' => 'order_success.php?order_id=' . $orderId,
                ],
            ],
        ], [
            self::chip('📦 Track order #' . $orderId, 'order', ['id' => $orderId]),
            self::chip('🧾 My orders', 'my_orders'),
            self::chip('🔥 Order more', 'popular'),
        ]);
    }
}

try {
    $assistant = new Assistant($conn);
    send_json($assistant->handle($input));
} catch (Throwable $e) {
    error_log('Assistant error: ' . $e->getMessage());
    send_json(['messages' => [['type' => 'text', 'text' => 'Oops! Something went wrong on our side. Please try again.']], 'chips' => []], 500);
}
