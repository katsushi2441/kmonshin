<?php
/**
 * Kurage AI 問診カルテ（kmonshin）
 *
 * 患者さん（お客様）がスマホで問診に答えると、受付・医師・施術者の画面に届き、
 * 院内で動く AI（Ollama などの OpenAI 互換の口）が、カルテに貼れる下書き（SOAP の形）にまとめる。
 *   答える人: QR コードか URL で問診を開いて答える → 受付番号が出る
 *   院内の人: ?p=list で届いた問診 → 開いて「AI で下書きを作る」→ 直してコピー、または保存
 *   （設定 KM_ORCA_URL を入れたとき）ORCA の患者番号で、患者の情報を読んで本人を確かめる（読むだけ）
 *   （設定 KM_SEJUTSU を true にしたとき）お客様の台帳と施術の記録。問診の下書きを最初の記録に入れられる
 *
 * AI が書くのは、患者さんが書いたことのまとめ（S）と、答えのない・はっきりしない点だけ。
 * 病名・病名の候補・原因の推測・治療や施術や薬の提案は書かせない。A（評価）と P（計画）は空欄のまま、人が書く。
 *
 * 置くもの: kmonshin.php / kmonshin_config.php（任意）/ kmonshin-mascot.png / lib/qrcode.min.js
 * データ : kmonshin_data/（SQLite。.htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・curl
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
if (is_file(__DIR__ . '/kmonshin_config.php')) require __DIR__ . '/kmonshin_config.php';
function km_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
km_def('KM_ORG_NAME', 'サンプルクリニック');          // 画面の上に出す医院・治療院の名前
km_def('KM_ADMIN_PASS', '');                         // 院内の画面の合言葉（空のままでは院内の画面に入れない）
km_def('KM_DATA_DIR', __DIR__ . '/kmonshin_data');
km_def('KM_DEMO', false);                            // デモ（訪問者ごとに別のデータを作り、2日で消す）
km_def('KM_FORMS', array('naika', 'seitai'));        // 使う問診票（naika=内科の一般外来・seitai=整体・鍼灸）
km_def('KM_SEJUTSU', false);                         // true でお客様の台帳と施術の記録を使う（整体院・鍼灸院向け）
km_def('KM_API_BASE', 'http://127.0.0.1:11434/v1');  // AI の口（OpenAI 互換）。院内の Ollama なら http://<そのPC>:11434/v1
km_def('KM_API_KEY', '');                            // AI の口の鍵（院内の Ollama なら空のまま）
km_def('KM_MODEL', 'gemma4:12b-it-qat');             // AI のモデル
km_def('KM_AI_PER_DAY', 200);                        // 1日に AI で下書きを作る回数の上限
km_def('KM_ORCA_URL', '');                           // ORCA（日レセ）の API の口。例 https://<WebORCA>/api（空なら ORCA の欄を出さない）
km_def('KM_ORCA_USER', '');
km_def('KM_ORCA_PASS', '');
km_def('KM_KEEP_DAYS', 0);                           // 問診を残す日数（0 ならずっと残す）
km_def('KM_API_TOKEN', '');                          // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
km_def('KM_BRAND_COLOR', '#0a7f8a');

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function km_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/kmonshin.php'), '?'); }
function km_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function km_base(): string { return (km_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . km_self(); }
function km_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return km_self() . ($q ? '?' . http_build_query($q) : ''); }
function km_cookie_path(): string { return rtrim(str_replace('\\', '/', dirname(km_self())), '/') . '/'; }
function km_now(): string { return date('Y-m-d H:i:s'); }
function km_staff_word(string $form = ''): string { return $form === 'seitai' || ($form === '' && KM_SEJUTSU) ? '施術者' : '医師'; }

/** デモのときの、訪問者ごとの置き場の記号（?d= で、スマホにも同じ置き場を渡せる）。 */
function km_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KM_DEMO) return $id;
    $g = (string)($_GET['d'] ?? ''); $c = (string)($_COOKIE['km_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $g) && is_dir(KM_DATA_DIR . '/demo/' . $g)) $id = $g;
    elseif (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KM_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c) setcookie('km_d', $id, array('expires' => time() + 86400 * 2, 'path' => km_cookie_path(), 'secure' => km_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function km_dir(): string
{
    $d = KM_DATA_DIR . (KM_DEMO ? '/demo/' . km_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (KM_DEMO) km_demo_sweep();
    }
    if (!is_file(KM_DATA_DIR . '/.htaccess')) @file_put_contents(KM_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function km_demo_sweep(): void
{
    foreach (glob(KM_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) {
        if (filemtime($d) > time() - 86400 * 2) continue;
        foreach (glob($d . '/*') ?: array() as $f) if (is_file($f)) @unlink($f);
        @rmdir($d);
    }
}
function km_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = km_dir() . '/kmonshin.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KM_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000;');
    $db->exec('CREATE TABLE IF NOT EXISTS intakes (id INTEGER PRIMARY KEY AUTOINCREMENT, form TEXT NOT NULL, created_at TEXT NOT NULL, name TEXT, answers TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT \'new\', orca_id TEXT, orca_info TEXT, draft TEXT, draft_at TEXT, draft_warn TEXT, customer_id INTEGER)');
    $db->exec('CREATE INDEX IF NOT EXISTS intakes_at ON intakes(created_at)');
    $db->exec('CREATE TABLE IF NOT EXISTS customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, kana TEXT, phone TEXT, birth TEXT, note TEXT, created_at TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS visits (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, day TEXT NOT NULL, parts TEXT, treatment TEXT, minutes INTEGER,
        next_plan TEXT, memo TEXT, intake_id INTEGER, who TEXT, created_at TEXT NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS visits_c ON visits(customer_id, day)');
    $db->exec('CREATE TABLE IF NOT EXISTS ai_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at TEXT NOT NULL, intake_id INTEGER, ok INTEGER, ms INTEGER)');
    if ($new && KM_DEMO) km_demo_seed($db);
    if (KM_DEMO) @touch(km_dir());
    if (KM_KEEP_DAYS > 0 && random_int(1, 50) === 1) {
        $cut = date('Y-m-d H:i:s', time() - 86400 * (int)KM_KEEP_DAYS);
        $s = $db->prepare('DELETE FROM intakes WHERE created_at < ? AND customer_id IS NULL'); $s->execute(array($cut));
    }
    return $db;
}
function km_intake(int $id): ?array { $s = km_db()->prepare('SELECT * FROM intakes WHERE id = ?'); $s->execute(array($id)); return $s->fetch() ?: null; }
function km_customer(int $id): ?array { $s = km_db()->prepare('SELECT * FROM customers WHERE id = ?'); $s->execute(array($id)); return $s->fetch() ?: null; }

/* ================= 問診票 ================= */
/** 問診票の定義。type: text / textarea / radio / check / scale / date。cond は [項目, 値] のとき出す。 */
function km_forms(): array
{
    $common = array(
        array('id' => 'name', 'label' => 'お名前', 'type' => 'text', 'req' => true, 'ph' => '例: 山田 花子'),
        array('id' => 'kana', 'label' => 'ふりがな', 'type' => 'text', 'ph' => '例: やまだ はなこ'),
        array('id' => 'birth', 'label' => '生年月日', 'type' => 'date'),
        array('id' => 'sex', 'label' => '性別', 'type' => 'radio', 'opts' => array('男性', '女性', '答えない')),
    );
    $since = array('id' => 'since', 'label' => 'いつからですか', 'type' => 'radio', 'opts' => array('今日', '2〜3日前', '1週間くらい前', '1か月くらい前', 'もっと前から'));
    $pain = array('id' => 'pain', 'label' => 'つらさ・痛みの強さ（0 = ない、10 = がまんできない）', 'type' => 'scale');
    return array(
        'naika' => array('title' => '内科の問診票', 'lead' => '診察の前に、今日のご様子を教えてください。分からないところは空けたままで大丈夫です。', 'q' => array_merge($common, array(
            array('id' => 'chief', 'label' => '今日はどうされましたか', 'type' => 'textarea', 'req' => true, 'ph' => '例: きのうの夜から熱があり、のどが痛い'),
            $since,
            array('id' => 'symptoms', 'label' => 'あてはまる症状', 'type' => 'check', 'opts' => array('熱', 'せき', 'たん', 'のどの痛み', '鼻水・鼻づまり', '頭痛', 'おなかの痛み', '下痢', '吐き気・吐いた', 'めまい', 'だるさ', '息苦しさ', '胸の痛み', '発疹・かゆみ')),
            array('id' => 'temp', 'label' => '測った体温（分かれば）', 'type' => 'text', 'ph' => '例: 38.2'),
            $pain,
            array('id' => 'history', 'label' => 'これまでにかかった病気・治療中の病気', 'type' => 'check', 'opts' => array('高血圧', '糖尿病', '心臓の病気', 'ぜんそく', '胃・腸の病気', '肝臓・腎臓の病気', 'がん', '特にない'), 'other' => true),
            array('id' => 'meds', 'label' => 'いま飲んでいる薬（お薬手帳の内容でも）', 'type' => 'textarea'),
            array('id' => 'allergy', 'label' => '薬や食べ物のアレルギー', 'type' => 'radio', 'opts' => array('ない', 'ある', '分からない'), 'other' => true),
            array('id' => 'pregnant', 'label' => '妊娠している・している可能性', 'type' => 'radio', 'opts' => array('ない', 'ある', '授乳中', '答えない'), 'cond' => array('sex', '女性')),
            array('id' => 'other', 'label' => 'ほかに伝えたいこと', 'type' => 'textarea'),
        ))),
        'seitai' => array('title' => '整体・鍼灸の問診票', 'lead' => '施術の前に、お体の様子を教えてください。分からないところは空けたままで大丈夫です。', 'q' => array_merge($common, array(
            array('id' => 'parts', 'label' => 'つらいところ', 'type' => 'check', 'req' => true, 'opts' => array('頭', '首', '肩', '背中', '腰', 'お尻', '股関節', 'ひざ', '足首・足', 'ひじ・手首', 'その他')),
            array('id' => 'chief', 'label' => 'どのようにつらいですか', 'type' => 'textarea', 'ph' => '例: 朝起きると腰が重く、前かがみになると痛む'),
            $since,
            array('id' => 'trigger', 'label' => 'きっかけ', 'type' => 'radio', 'opts' => array('思い当たらない', '仕事・家事', 'スポーツ', '転んだ・ぶつけた', '事故'), 'other' => true),
            $pain,
            array('id' => 'worse', 'label' => 'つらくなるとき', 'type' => 'check', 'opts' => array('朝起きたとき', '座っているとき', '立っているとき', '歩くとき', '前かがみ', '上を向く', '寝返り', '夕方になると')),
            array('id' => 'numb', 'label' => 'しびれ', 'type' => 'radio', 'opts' => array('ない', 'ある'), 'other' => true),
            array('id' => 'hospital', 'label' => '病院・整形外科への通院', 'type' => 'radio', 'opts' => array('通っていない', '通っている'), 'other' => true),
            array('id' => 'care', 'label' => '施術で気をつけてほしいこと・苦手なこと', 'type' => 'textarea', 'ph' => '例: 強く押されるのが苦手'),
            array('id' => 'goal', 'label' => 'どうなりたいですか', 'type' => 'textarea', 'ph' => '例: 孫を抱っこできるようになりたい'),
        ))),
    );
}
function km_form(string $f): ?array { $all = km_forms(); return in_array($f, (array)KM_FORMS, true) && isset($all[$f]) ? $all[$f] : null; }

/** POST から答えを読む。返すのは [項目id => 文字列]（空は入れない）。 */
function km_read_answers(array $form): array
{
    $a = array();
    foreach ($form['q'] as $q) {
        $k = $q['id']; $v = '';
        if ($q['type'] === 'check') {
            $vals = array_values(array_intersect((array)($_POST[$k] ?? array()), $q['opts']));
            $v = implode('、', $vals);
        } elseif ($q['type'] === 'radio') {
            $v = in_array((string)($_POST[$k] ?? ''), $q['opts'], true) ? (string)$_POST[$k] : '';
        } elseif ($q['type'] === 'scale') {
            $n = (string)($_POST[$k] ?? ''); $v = preg_match('/^(10|[0-9])$/', $n) ? $n : '';
        } elseif ($q['type'] === 'date') {
            $d = (string)($_POST[$k] ?? ''); $v = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '';
        } else {
            $v = trim(mb_substr((string)($_POST[$k] ?? ''), 0, $q['type'] === 'textarea' ? 1000 : 100));
        }
        if (!empty($q['other'])) { $o = trim(mb_substr((string)($_POST[$k . '_o'] ?? ''), 0, 300)); if ($o !== '') $v = $v !== '' ? $v . '（' . $o . '）' : $o; }
        if (!empty($q['cond']) && ($a[$q['cond'][0]] ?? '') !== $q['cond'][1]) $v = '';
        $v = (string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $v);
        if ($v !== '') $a[$k] = $v;
    }
    return $a;
}
/** 答えを「項目: 答え」の行にする（AI に渡す・画面に出す）。 */
function km_answer_lines(array $form, array $a, bool $with_name = false): array
{
    $r = array();
    foreach ($form['q'] as $q) {
        if (!isset($a[$q['id']])) continue;
        if (!$with_name && in_array($q['id'], array('name', 'kana'), true)) continue;
        $v = $a[$q['id']]; if ($q['type'] === 'scale') $v .= ' / 10';
        $r[] = array($q['label'], $v);
    }
    return $r;
}
function km_age(string $birth): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth)) return '';
    $b = new DateTime($birth); $n = new DateTime('today'); return $b > $n ? '' : (string)$b->diff($n)->y;
}

/* ================= AI の下書き ================= */
function km_ai_system(string $form): string
{
    $who = $form === 'seitai' ? '整体院・鍼灸院' : '診療所';
    return "あなたは{$who}で、患者さんが書いた問診票を、" . km_staff_word($form) . "が読みやすい形に整理する係です。\n"
        . "決まり:\n"
        . "- 問診票に書かれていることだけを使う。書かれていないことを足さない。\n"
        . "- 病名、病名の候補、原因の推測、重い・軽いの判断、緊急かどうかの判断、治療・施術・薬・検査の提案は、決して書かない。「〜の疑い」「〜の可能性」「〜と考えられる」も書かない。\n"
        . "- まとめは、カルテの S（主観）に貼る文として、である調・体言止めで3〜6文。患者さんの言葉の意味を変えない。\n"
        . "- 確認したい点は、問診票で答えが空いている・あいまいな・答えどうしが食い違う点を、患者さんに聞く質問の形で最大5つ。\n"
        . "- 出力は JSON だけ。形は {\"s\":\"まとめ\",\"check\":[\"質問\",...]}";
}
/** OpenAI 互換の口に1回送る。返すのは [本文, エラー]。 */
function km_llm(array $messages): array
{
    $body = array('model' => KM_MODEL, 'messages' => $messages, 'temperature' => 0.2, 'max_tokens' => 900, 'stream' => false, 'reasoning_effort' => 'none');
    $ch = curl_init(rtrim((string)KM_API_BASE, '/') . '/chat/completions');
    $hd = array('Content-Type: application/json'); if (KM_API_KEY !== '') $hd[] = 'Authorization: Bearer ' . KM_API_KEY;
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => $hd,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 150));
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($res === false) return array('', 'AI につながりませんでした（' . $err . '）');
    $j = json_decode((string)$res, true);
    if ($code !== 200 || !is_array($j)) return array('', 'AI がエラーを返しました（HTTP ' . $code . '）');
    $t = (string)($j['choices'][0]['message']['content'] ?? '');
    return $t === '' ? array('', 'AI の答えが空でした') : array($t, '');
}
/** 推測や判断に見える言い回し。見つけたら、消さずに「確かめてください」と出す。 */
function km_guess_words(string $t): array
{
    preg_match_all('/(疑い|可能性|考えられ|思われ|でしょう|診断|病名|処方|すすめ|勧め|推奨|した方が|したほうが|べき|重症|軽症|緊急)/u', $t, $m);
    return array_values(array_unique($m[1]));
}
/** 問診1件から下書きを作って保存する。返すのは エラー（無ければ空）。 */
function km_make_draft(array $row): string
{
    $form = km_forms()[$row['form']] ?? null; if (!$form) return '問診票の種類が分かりません。';
    $db = km_db();
    $n = (int)$db->query("SELECT COUNT(*) FROM ai_log WHERE at >= '" . date('Y-m-d') . "'")->fetchColumn();
    if ($n >= (KM_DEMO ? 20 : (int)KM_AI_PER_DAY)) return '今日 AI で下書きを作れる回数を使い切りました。';
    $a = json_decode((string)$row['answers'], true) ?: array();
    $lines = array(); foreach (km_answer_lines($form, array_diff_key($a, array('birth' => 1))) as $l) $lines[] = '- ' . $l[0] . ': ' . $l[1]; // 生年月日は送らず、年齢だけ下で足す
    if (($age = km_age((string)($a['birth'] ?? ''))) !== '') $lines[] = '- 年齢: ' . $age . '歳';
    $user = "問診票（{$form['title']}）の答え:\n" . implode("\n", $lines);
    $t0 = microtime(true);
    [$txt, $err] = km_llm(array(array('role' => 'system', 'content' => km_ai_system((string)$row['form'])), array('role' => 'user', 'content' => $user)));
    $ms = (int)round((microtime(true) - $t0) * 1000);
    $db->prepare('INSERT INTO ai_log (at, intake_id, ok, ms) VALUES (?,?,?,?)')->execute(array(km_now(), (int)$row['id'], $err === '' ? 1 : 0, $ms));
    if ($err !== '') return $err;
    $s = ''; $check = array();
    if (preg_match('/\{.*\}/su', $txt, $m) && is_array($j = json_decode($m[0], true))) {
        $s = trim((string)($j['s'] ?? '')); foreach ((array)($j['check'] ?? array()) as $c) if (is_string($c) && trim($c) !== '') $check[] = trim($c);
    }
    if ($s === '') $s = trim($txt);
    $check = array_slice($check, 0, 5);
    $o = array();
    if (isset($a['temp'])) $o[] = '体温 ' . $a['temp'] . '（本人の申告）';
    if (isset($a['pain'])) $o[] = 'つらさ・痛みの強さ ' . $a['pain'] . '/10（本人の申告）';
    $w = km_staff_word((string)$row['form']);
    $draft = "S）" . $s . "\n"
        . "O）" . ($o ? implode('・', $o) . '。' : '') . "（所見は{$w}が記入）\n"
        . "A）（{$w}が記入）\n"
        . "P）（{$w}が記入）";
    if ($check) $draft .= "\n\n確認したい点:\n・" . implode("\n・", $check);
    $warn = km_guess_words($s . "\n" . implode("\n", $check)); // 確認したい点の文も見る
    $db->prepare('UPDATE intakes SET draft = ?, draft_at = ?, draft_warn = ?, status = CASE WHEN status = \'new\' THEN \'draft\' ELSE status END WHERE id = ?')
       ->execute(array($draft, km_now(), $warn ? implode('・', $warn) : null, (int)$row['id']));
    return '';
}

/* ================= ORCA（読むだけ） ================= */
/** 患者番号で ORCA の患者の情報を読む。返すのは [情報, エラー]。 */
function km_orca_patient(string $pid): array
{
    if (KM_ORCA_URL === '') return array(null, 'ORCA の設定がありません。');
    if (!preg_match('/^[0-9]{1,20}$/', $pid)) return array(null, '患者番号は数字で入れてください。');
    $ch = curl_init(rtrim((string)KM_ORCA_URL, '/') . '/api01rv2/patientgetv2?id=' . rawurlencode($pid) . '&format=json');
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20, CURLOPT_USERPWD => KM_ORCA_USER . ':' . KM_ORCA_PASS));
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = is_string($res) ? json_decode($res, true) : null;
    $r = $j['patientinfores'] ?? null;
    if ($code !== 200 || !is_array($r)) return array(null, 'ORCA から読めませんでした（HTTP ' . $code . '）。');
    if (($r['Api_Result'] ?? '') !== '00') return array(null, 'ORCA: ' . (string)($r['Api_Result_Message'] ?? '患者が見つかりません'));
    $p = $r['Patient_Information'] ?? array();
    return array(array(
        'id' => (string)($p['Patient_ID'] ?? $pid), 'name' => (string)($p['WholeName'] ?? ''), 'kana' => (string)($p['WholeName_inKana'] ?? ''),
        'birth' => (string)($p['BirthDate'] ?? ''), 'sex' => array('1' => '男性', '2' => '女性')[(string)($p['Sex'] ?? '')] ?? '',
        'first' => (string)($p['FirstVisit_Date'] ?? ''), 'last' => (string)($p['LastVisit_Date'] ?? ''),
    ), '');
}

/* ================= 画面の枠 ================= */
function km_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('X-Robots-Tag: noindex'); header('Cache-Control: no-store');
    header('Referrer-Policy: same-origin'); header('X-Content-Type-Options: nosniff'); header("X-Frame-Options: SAMEORIGIN");
    $c = h(KM_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . '<meta name="robots" content="noindex"><meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#075a63;--ink:#12202f;--mut:#5d6b7a;--line:#dbe5e9;--paper:#f4f8f9;--ng:#c62828;--warn:#b26a00;--ok:#0a8f5b}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:860px;margin:0 auto;padding:14px}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:17px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:20px;margin:2px 0 8px;line-height:1.4}h2{font-size:16.5px;margin:0 0 8px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:14px;padding:13px 20px;font-size:16px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.big{width:100%;font-size:18px;padding:17px 12px}.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #b9c7d2}.btn.sm{font-size:13.5px;padding:7px 13px;border-radius:10px;white-space:nowrap;flex:0 0 auto}'
       . '.tag{display:inline-block;flex:0 0 auto;align-self:center;border-radius:99px;padding:1px 10px;font-size:12px;line-height:1.7;font-weight:800;color:#fff;white-space:nowrap}.tag.new{background:var(--warn)}.tag.draft{background:var(--b)}.tag.done{background:#7b8a97}'
       . 'input[type=text],input[type=password],input[type=search],input[type=date],input[type=number],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:10px 12px;background:#fff;color:var(--ink)}textarea{min-height:84px}'
       . 'label.f,.f{display:block;font-size:14.5px;font-weight:800;margin:16px 0 6px}.req{color:var(--ng);font-size:12px;margin-left:6px}'
       . '.opts{display:flex;flex-wrap:wrap;gap:8px}.opts label{display:inline-flex;align-items:center;gap:6px;border:2px solid var(--line);border-radius:99px;padding:7px 14px;font-size:15px;background:#fff;cursor:pointer}'
       . '.opts input{width:18px;height:18px;margin:0;accent-color:var(--b)}.opts label:has(input:checked){border-color:var(--b);background:#e8f5f6;font-weight:800}'
       . '.scale{display:grid;grid-template-columns:repeat(11,minmax(0,1fr));gap:4px}.scale label{border:2px solid var(--line);border-radius:9px;text-align:center;padding:8px 0;font-weight:800;cursor:pointer;background:#fff}.scale input{display:none}.scale label:has(input:checked){background:var(--b);color:#fff;border-color:var(--b)}'
       . '.row{display:grid;gap:10px;margin-top:14px}.two{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px}.two>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:14px}th,td{border-bottom:1px solid var(--line);padding:8px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#f1f6f7;white-space:nowrap}'
       . 'table.qa th{width:34%;white-space:normal;font-weight:700;color:var(--mut)}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f6ee;border:1px solid #9ed3b6;color:#0a5c3b;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.warn-msg{background:#fff4e0;border:1px solid #e9b96e;color:#7a4a00;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.draftbox{font-family:inherit;font-size:15px;line-height:1.75;min-height:260px}.big-no{font-size:56px;font-weight:900;color:var(--bd);line-height:1.2;text-align:center;margin:10px 0}'
       . '.list a.item{display:flex;gap:10px;align-items:center;padding:11px 4px;border-bottom:1px solid var(--line);color:var(--ink);text-decoration:none;min-width:0}.list a.item b{font-size:16px}.list a.item .t{min-width:0;flex:1}.list a.item .t span{display:block;font-size:13px;color:var(--mut);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
       . '.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}'
       . '[hidden]{display:none!important}'
       . 'footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:520px){nav.tabs{margin-left:0;width:100%}.scale label{padding:7px 0;font-size:13px}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff}.card{border:0;padding:0}}'
       . '</style></head><body>';
}
function km_top(string $on = '', bool $staff = true): void
{
    $tabs = array('list' => '届いた問診'); if (KM_SEJUTSU) $tabs['customers'] = 'お客様・施術の記録'; $tabs['qr'] = '問診の QR';
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h($staff ? km_u('list') : km_u()) . '"><img src="kmonshin-mascot.png" width="32" height="36" alt="Kurage"><span>Kurage AI 問診カルテ<small>' . h(KM_ORG_NAME) . '</small></span></a>';
    if ($staff && km_is_staff()) { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(km_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KM_DEMO) echo '<div class="demo">これはデモです。入れた内容はあなた専用で、ほかの人には見えません。2日たつと消えます。<b>実在の方のお名前や体の情報は入れないでください。</b></div>';
}
function km_foot(): void
{
    echo '</div><footer>Kurage AI 問診カルテ · <a href="https://kappstore.exbridge.jp/" target="_blank" rel="noopener">株式会社エクスブリッジ</a></footer></body></html>';
}
function km_csrf(): string { if (empty($_SESSION['km_csrf'])) $_SESSION['km_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['km_csrf']) . '">'; }
function km_csrf_ok(): bool { return isset($_SESSION['km_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['km_csrf'], (string)$_POST['csrf']); }
// ログインの印は、置いたフォルダと合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function km_fp(): string { return hash('sha256', __DIR__ . "\0" . (string)KM_ADMIN_PASS); }
function km_is_staff(): bool { return KM_DEMO || (KM_ADMIN_PASS !== '' && isset($_SESSION['km_staff']) && hash_equals(km_fp(), (string)$_SESSION['km_staff'])); }
function km_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function km_status_tag(string $s): string { $t = array('new' => '未対応', 'draft' => '下書きあり', 'done' => '済み')[$s] ?? $s; return '<span class="tag ' . h($s) . '">' . h($t) . '</span>'; }

/* ================= 入口 ================= */
session_name('kmonshin_' . substr(hash('sha256', __DIR__), 0, 12)); session_start();
$p = (string)($_GET['p'] ?? '');
if (($_GET['api'] ?? '') === 'mcp') { km_api_mcp(); exit; }
$staff_pages = array('list', 'view', 'qr', 'customers', 'customer');
if (in_array($p, $staff_pages, true) && !km_is_staff()) { km_page_login($p); exit; }
switch ($p) {
    case 'form': km_page_form(); break;
    case 'list': km_page_list(); break;
    case 'view': km_page_view(); break;
    case 'qr': km_page_qr(); break;
    case 'customers': KM_SEJUTSU ? km_page_customers() : km_page_list(); break;
    case 'customer': KM_SEJUTSU ? km_page_customer() : km_page_list(); break;
    case 'login': km_page_login('list'); break;
    case 'logout': $_SESSION = array(); header('Location: ' . km_u()); break;
    default: km_page_home();
}

/* ================= 答える人の画面 ================= */
function km_page_home(): void
{
    km_head('問診｜' . KM_ORG_NAME); km_top('', false);
    echo '<div class="card"><h1>問診にお答えください</h1><p class="mut">' . h(KM_ORG_NAME) . 'の問診です。お答えいただいた内容は、' . h(km_staff_word()) . 'と受付だけが見ます。</p><div class="row">';
    foreach ((array)KM_FORMS as $f) if ($form = km_form($f)) echo '<a class="btn big" href="' . h(km_u('form', array('f' => $f) + (KM_DEMO ? array('d' => km_sandbox()) : array()))) . '">' . h($form['title']) . '</a>';
    echo '</div></div><p class="mut" style="text-align:center"><a href="' . h(km_u('list')) . '">院内の方はこちら</a></p>';
    km_foot();
}
function km_page_form(): void
{
    $f = (string)($_GET['f'] ?? ''); $form = km_form($f);
    if (!$form) { header('Location: ' . km_u()); return; }
    $err = ''; $a = array();
    if (km_post()) {
        $a = km_read_answers($form);
        if ((string)($_POST['website'] ?? '') !== '') $err = '送れませんでした。';
        else foreach ($form['q'] as $q) if (!empty($q['req']) && !isset($a[$q['id']])) { $err = '「' . $q['label'] . '」にお答えください。'; break; }
        if ($err === '') {
            $db = km_db();
            $db->prepare('INSERT INTO intakes (form, created_at, name, answers) VALUES (?,?,?,?)')->execute(array($f, km_now(), (string)($a['name'] ?? ''), json_encode($a, JSON_UNESCAPED_UNICODE)));
            $id = (int)$db->lastInsertId();
            km_head('受け付けました｜' . KM_ORG_NAME); km_top('', false);
            echo '<div class="card" style="text-align:center"><h1>ありがとうございました</h1><p>問診を受け付けました。受付で、この番号をお伝えください。</p><div class="big-no">' . $id . '</div>'
               . '<p class="mut">' . h(date('n月j日 H:i')) . '</p></div>';
            if (KM_DEMO) echo '<div class="card"><p>デモでは、このまま院内の画面で、届いた問診と AI の下書きを見られます。</p><a class="btn" href="' . h(km_u('view', array('id' => $id))) . '">院内の画面で見る</a></div>';
            km_foot(); return;
        }
    }
    km_head($form['title'] . '｜' . KM_ORG_NAME); km_top('', false);
    echo '<form class="card" method="post" action="' . h(km_u('form', array('f' => $f) + (KM_DEMO ? array('d' => km_sandbox()) : array()))) . '"><h1>' . h($form['title']) . '</h1><p class="mut">' . h($form['lead']) . '</p>';
    if ($err) echo '<div class="err">' . h($err) . '</div>';
    echo '<div class="hp"><label>website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
    foreach ($form['q'] as $q) {
        $k = $q['id']; $v = (string)($_POST[$k] ?? ''); $cond = !empty($q['cond']) ? ' data-cond="' . h($q['cond'][0]) . '" data-val="' . h($q['cond'][1]) . '"' : '';
        echo '<div class="q"' . $cond . '><span class="f">' . h($q['label']) . (!empty($q['req']) ? '<span class="req">必須</span>' : '') . '</span>';
        switch ($q['type']) {
            case 'textarea': echo '<textarea name="' . h($k) . '" maxlength="1000" placeholder="' . h($q['ph'] ?? '') . '">' . h($v) . '</textarea>'; break;
            case 'date': echo '<input type="date" name="' . h($k) . '" value="' . h($v) . '" max="' . date('Y-m-d') . '">'; break;
            case 'scale':
                echo '<div class="scale">'; for ($i = 0; $i <= 10; $i++) echo '<label><input type="radio" name="' . h($k) . '" value="' . $i . '"' . ($v === (string)$i ? ' checked' : '') . '>' . $i . '</label>'; echo '</div>'; break;
            case 'radio': case 'check':
                $multi = $q['type'] === 'check'; $sel = $multi ? (array)($_POST[$k] ?? array()) : array($v);
                echo '<div class="opts">';
                foreach ($q['opts'] as $o) echo '<label><input type="' . ($multi ? 'checkbox' : 'radio') . '" name="' . h($k) . ($multi ? '[]' : '') . '" value="' . h($o) . '"' . (in_array($o, $sel, true) ? ' checked' : '') . '>' . h($o) . '</label>';
                echo '</div>'; break;
            default: echo '<input type="text" name="' . h($k) . '" value="' . h($v) . '" maxlength="100" placeholder="' . h($q['ph'] ?? '') . '"' . ($k === 'name' ? ' autocomplete="name"' : '') . '>';
        }
        if (!empty($q['other'])) echo '<input type="text" name="' . h($k) . '_o" value="' . h((string)($_POST[$k . '_o'] ?? '')) . '" maxlength="300" placeholder="くわしく（あれば）" style="margin-top:8px">';
        echo '</div>';
    }
    echo '<div class="row"><button class="btn big">送る</button></div><p class="mut" style="margin-top:10px">送った内容は、' . h(KM_ORG_NAME) . 'の院内の画面だけで見られます。</p></form>'
       . '<script>(function(){function upd(){document.querySelectorAll("[data-cond]").forEach(function(el){var c=document.querySelector("input[name=\""+el.dataset.cond+"\"]:checked");el.hidden=!(c&&c.value===el.dataset.val)})}document.addEventListener("change",upd);upd()})();</script>';
    km_foot();
}

/* ================= 院内の画面 ================= */
function km_page_list(): void
{
    $db = km_db(); $day = (string)($_GET['day'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = date('Y-m-d');
    $s = $db->prepare('SELECT id, form, created_at, name, status, orca_id FROM intakes WHERE substr(created_at,1,10) = ? ORDER BY id DESC'); $s->execute(array($day)); $rows = $s->fetchAll();
    km_head('届いた問診｜Kurage AI 問診カルテ'); km_top('list');
    echo '<div class="card"><div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><h1 style="margin:0">届いた問診</h1><form method="get" action="' . h(km_self()) . '" style="margin-left:auto;display:flex;gap:6px"><input type="hidden" name="p" value="list"><input type="date" name="day" value="' . h($day) . '" style="width:auto"><button class="btn sm">表示</button></form></div>';
    echo '<p class="mut">' . h(date('n月j日', strtotime($day))) . '・' . count($rows) . '件</p><div class="list">';
    if (!$rows) echo '<p class="mut">この日の問診はまだありません。問診の QR を受付に置くと、患者さんのスマホから届きます。</p>';
    $forms = km_forms();
    foreach ($rows as $r) {
        echo '<a class="item" href="' . h(km_u('view', array('id' => $r['id']))) . '"><b>' . (int)$r['id'] . '</b><span class="t">' . h($r['name'] !== '' ? $r['name'] : '（お名前なし）') . ' 様<span>' . h(substr($r['created_at'], 11, 5)) . '・' . h($forms[$r['form']]['title'] ?? $r['form']) . ($r['orca_id'] ? '・ORCA ' . h($r['orca_id']) : '') . '</span></span>' . km_status_tag($r['status']) . '</a>';
    }
    echo '</div></div>';
    km_foot();
}
function km_page_view(): void
{
    $id = (int)($_GET['id'] ?? 0); $row = km_intake($id);
    if (!$row) { header('Location: ' . km_u('list')); return; }
    $msg = ''; $err = '';
    if (km_post()) {
        if (!km_csrf_ok()) $err = '画面を開き直してから、もう一度押してください。';
        else {
            $act = (string)($_POST['act'] ?? '');
            if ($act === 'draft') { $e = km_make_draft($row); if ($e !== '') $err = $e; else $msg = 'AI で下書きを作りました。内容を確かめて、直してからお使いください。'; }
            elseif ($act === 'save') { km_db()->prepare('UPDATE intakes SET draft = ?, status = ? WHERE id = ?')->execute(array(mb_substr((string)($_POST['draft'] ?? ''), 0, 6000), !empty($_POST['done']) ? 'done' : 'draft', $id)); $msg = '保存しました。'; }
            elseif ($act === 'orca') {
                [$info, $e] = km_orca_patient(trim((string)($_POST['orca_id'] ?? '')));
                if ($e !== '') $err = $e; else { km_db()->prepare('UPDATE intakes SET orca_id = ?, orca_info = ? WHERE id = ?')->execute(array($info['id'], json_encode($info, JSON_UNESCAPED_UNICODE), $id)); $msg = 'ORCA の患者の情報を読みました。問診のお名前と同じ方か確かめてください。'; }
            } elseif ($act === 'to_customer' && KM_SEJUTSU && $row['form'] === 'seitai') { $cid = km_intake_to_visit($row); header('Location: ' . km_u('customer', array('id' => $cid, 'added' => 1))); return; }
            $row = km_intake($id);
        }
    }
    $form = km_forms()[$row['form']] ?? array('title' => $row['form'], 'q' => array());
    $a = json_decode((string)$row['answers'], true) ?: array();
    km_head('問診 ' . $id . '｜Kurage AI 問診カルテ'); km_top('list');
    echo '<p class="noprint"><a href="' . h(km_u('list', array('day' => substr($row['created_at'], 0, 10)))) . '">← 届いた問診</a></p>';
    if ($msg) echo '<div class="ok-msg">' . h($msg) . '</div>'; if ($err) echo '<div class="err">' . h($err) . '</div>';
    $age = km_age((string)($a['birth'] ?? ''));
    echo '<div class="card"><div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><h1 style="margin:0">' . $id . '　' . h(($a['name'] ?? '') !== '' ? $a['name'] : '（お名前なし）') . ' 様</h1>' . km_status_tag($row['status']) . '</div>'
       . '<p class="mut">' . h(implode('・', array_filter(array((string)($a['kana'] ?? ''), $age !== '' ? $age . '歳' : '', (string)($a['sex'] ?? ''), $form['title'], date('n月j日 H:i', strtotime($row['created_at']))), 'strlen'))) . '</p>'
       . '<div class="scroll-x"><table class="qa">';
    foreach (km_answer_lines($form, $a) as $l) echo '<tr><th>' . h($l[0]) . '</th><td>' . nl2br(h($l[1])) . '</td></tr>';
    echo '</table></div></div>';
    if (KM_ORCA_URL !== '' && $row['form'] !== 'seitai') {
        $oi = json_decode((string)$row['orca_info'], true);
        echo '<div class="card noprint"><h2>ORCA の患者と照らし合わせる</h2>';
        if ($oi) echo '<p>患者番号 <b>' . h($oi['id']) . '</b>　' . h($oi['name']) . '（' . h($oi['kana']) . '）・' . h($oi['birth']) . ' 生・' . h($oi['sex']) . '<br><span class="mut">初診 ' . h($oi['first']) . '・最終来院 ' . h($oi['last']) . '</span></p>';
        echo '<form method="post" action="' . h(km_u('view', array('id' => $id))) . '" style="display:flex;gap:8px;flex-wrap:wrap">' . km_csrf() . '<input type="hidden" name="act" value="orca"><input type="text" name="orca_id" inputmode="numeric" placeholder="患者番号" value="' . h($row['orca_id'] ?? '') . '" style="max-width:200px"><button class="btn sm">ORCA から読む</button></form>'
           . '<p class="mut" style="margin-top:8px">ORCA からは読むだけで、ORCA の中身は変えません。</p></div>';
    }
    echo '<div class="card"><h2>カルテの下書き</h2>';
    if ($row['draft'] === null || $row['draft'] === '') {
        echo '<p class="mut">AI が、問診の答えを S（患者さんの訴え）にまとめ、答えのない点を「確認したい点」に挙げます。A（評価）と P（計画）は空欄のままで、' . h(km_staff_word((string)$row['form'])) . 'が書きます。病名や施術・治療の提案は書きません。</p>'
           . '<form method="post" action="' . h(km_u('view', array('id' => $id))) . '" class="noprint" onsubmit="this.querySelector(\'button\').disabled=true;this.querySelector(\'button\').textContent=\'AI が書いています（1分ほど）…\'">' . km_csrf() . '<input type="hidden" name="act" value="draft"><button class="btn">AI で下書きを作る</button></form>';
    } else {
        if ($row['draft_warn']) echo '<div class="warn-msg">AI の文に「' . h($row['draft_warn']) . '」という言葉があります。推測や判断が混ざっていないか、確かめてください。</div>';
        echo '<form method="post" action="' . h(km_u('view', array('id' => $id))) . '">' . km_csrf() . '<input type="hidden" name="act" value="save"><textarea class="draftbox" id="draft" name="draft">' . h($row['draft']) . '</textarea>'
           . '<p class="mut">AI が作った下書きです（' . h(date('n/j H:i', strtotime((string)$row['draft_at']))) . '）。必ず読んで直してから、カルテに貼ってください。</p>'
           . '<div style="display:flex;gap:8px;flex-wrap:wrap" class="noprint"><button type="button" class="btn" onclick="navigator.clipboard.writeText(document.getElementById(\'draft\').value).then(function(){alert(\'コピーしました\')})">コピーする</button>'
           . '<button class="btn ghost">保存する</button><label class="mut" style="display:inline-flex;align-items:center;gap:6px"><input type="checkbox" name="done" value="1"' . ($row['status'] === 'done' ? ' checked' : '') . '>済みにする</label></div></form>'
           . '<form method="post" action="' . h(km_u('view', array('id' => $id))) . '" class="noprint" style="margin-top:10px">' . km_csrf() . '<input type="hidden" name="act" value="draft"><button class="btn sm gray" onclick="return confirm(\'下書きを作り直します。いまの下書きは上書きされます。\')">AI で作り直す</button></form>';
        if (KM_SEJUTSU && $row['form'] === 'seitai') echo '<form method="post" action="' . h(km_u('view', array('id' => $id))) . '" class="noprint" style="margin-top:10px">' . km_csrf() . '<input type="hidden" name="act" value="to_customer"><button class="btn sm">' . ($row['customer_id'] ? 'このお客様の施術の記録を開く' : '施術の記録に入れる（お客様の台帳に足す）') . '</button></form>';
    }
    echo '</div>';
    km_foot();
}
function km_page_qr(): void
{
    km_head('問診の QR｜Kurage AI 問診カルテ'); km_top('qr');
    echo '<div class="card"><h1>問診の QR コード</h1><p class="mut">印刷して受付に置くと、患者さんがスマホで読んで問診に答えられます。</p><div style="display:flex;gap:16px;flex-wrap:wrap">';
    foreach ((array)KM_FORMS as $f) {
        if (!($form = km_form($f))) continue;
        $u = km_base() . '?' . http_build_query(array('p' => 'form', 'f' => $f) + (KM_DEMO ? array('d' => km_sandbox()) : array()));
        echo '<div style="text-align:center;border:1px solid var(--line);border-radius:14px;padding:12px;min-width:0"><b>' . h($form['title']) . '</b><div data-u="' . h($u) . '" style="width:190px;margin:6px auto"></div><a class="mut" href="' . h($u) . '" style="word-break:break-all;font-size:12px">' . h($u) . '</a></div>';
    }
    echo '</div><div class="row noprint"><button class="btn ghost" onclick="print()">印刷する</button></div></div>'
       . '<script src="lib/qrcode.min.js"></script><script>document.querySelectorAll("[data-u]").forEach(function(el){var q=qrcode(0,"M");q.addData(el.dataset.u);q.make();el.innerHTML=q.createSvgTag({cellSize:5,margin:3})});</script>';
    km_foot();
}
function km_page_login(string $back): void
{
    $err = '';
    if (km_post()) {
        if (KM_ADMIN_PASS === '') $err = '合言葉が設定されていません。kmonshin_config.php に KM_ADMIN_PASS を書いてください。';
        elseif (!km_csrf_ok()) $err = '画面を開き直してから、もう一度入れてください。';
        else {
            usleep(400000);
            if (hash_equals((string)KM_ADMIN_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['km_staff'] = km_fp(); header('Location: ' . km_u($back ?: 'list')); exit; }
            $err = '合言葉が違います。';
        }
    }
    km_head('院内の入口｜Kurage AI 問診カルテ'); km_top('', false);
    echo '<form class="card" method="post" action="' . h(km_u('login')) . '" style="max-width:420px">' . km_csrf() . '<h1>院内の入口</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<label class="f" for="pass">合言葉</label><input type="password" id="pass" name="pass" autocomplete="current-password" required><div class="row"><button class="btn">入る</button></div></form>';
    km_foot();
}

/* ================= お客様と施術の記録（KM_SEJUTSU） ================= */
/** 問診を、お客様の台帳と施術の記録（1回目）に入れる。返すのはお客様の id。 */
function km_intake_to_visit(array $row): int
{
    $db = km_db();
    if ($row['customer_id']) return (int)$row['customer_id'];
    $a = json_decode((string)$row['answers'], true) ?: array();
    $name = trim((string)($a['name'] ?? '')) ?: '（お名前なし）';
    $s = $db->prepare('SELECT id FROM customers WHERE name = ? AND IFNULL(birth,\'\') = ? LIMIT 1'); $s->execute(array($name, (string)($a['birth'] ?? ''))); $cid = (int)($s->fetchColumn() ?: 0);
    if (!$cid) { $db->prepare('INSERT INTO customers (name, kana, birth, created_at) VALUES (?,?,?,?)')->execute(array($name, (string)($a['kana'] ?? ''), (string)($a['birth'] ?? ''), km_now())); $cid = (int)$db->lastInsertId(); }
    $memo = (string)$row['draft']; if (($a['care'] ?? '') !== '') $memo .= "\n\n気をつけること（問診より）: " . $a['care'];
    $db->prepare('INSERT INTO visits (customer_id, day, parts, memo, intake_id, created_at) VALUES (?,?,?,?,?,?)')->execute(array($cid, substr($row['created_at'], 0, 10), (string)($a['parts'] ?? ''), $memo, (int)$row['id'], km_now()));
    $db->prepare('UPDATE intakes SET customer_id = ? WHERE id = ?')->execute(array($cid, (int)$row['id']));
    return $cid;
}
function km_page_customers(): void
{
    $q = trim((string)($_GET['q'] ?? '')); $db = km_db();
    if ($q !== '') { $s = $db->prepare('SELECT c.*, (SELECT MAX(day) FROM visits v WHERE v.customer_id = c.id) last, (SELECT COUNT(*) FROM visits v WHERE v.customer_id = c.id) n FROM customers c WHERE name LIKE ? OR kana LIKE ? OR phone LIKE ? ORDER BY last DESC LIMIT 200'); $s->execute(array("%$q%", "%$q%", "%$q%")); }
    else $s = $db->query('SELECT c.*, (SELECT MAX(day) FROM visits v WHERE v.customer_id = c.id) last, (SELECT COUNT(*) FROM visits v WHERE v.customer_id = c.id) n FROM customers c ORDER BY last DESC LIMIT 200');
    $rows = $s->fetchAll();
    km_head('お客様・施術の記録｜Kurage AI 問診カルテ'); km_top('customers');
    echo '<div class="card"><h1>お客様・施術の記録</h1><form method="get" action="' . h(km_self()) . '" style="display:flex;gap:6px"><input type="hidden" name="p" value="customers"><input type="search" name="q" value="' . h($q) . '" placeholder="お名前・ふりがな・電話"><button class="btn sm">探す</button></form><div class="list" style="margin-top:8px">';
    if (!$rows) echo '<p class="mut">まだお客様がいません。問診を開いて「施術の記録に入れる」を押すと、台帳に足されます。</p>';
    foreach ($rows as $r) echo '<a class="item" href="' . h(km_u('customer', array('id' => $r['id']))) . '"><span class="t"><b>' . h($r['name']) . '</b> 様<span>' . h($r['kana']) . ' · 施術 ' . (int)$r['n'] . '回' . ($r['last'] ? ' · 最後 ' . h($r['last']) : '') . '</span></span></a>';
    echo '</div></div>';
    km_foot();
}
function km_page_customer(): void
{
    $id = (int)($_GET['id'] ?? 0); $c = km_customer($id); $db = km_db();
    if (!$c) { header('Location: ' . km_u('customers')); return; }
    $msg = !empty($_GET['added']) ? '問診の下書きを、施術の記録に入れました。' : ''; $err = '';
    if (km_post()) {
        if (!km_csrf_ok()) $err = '画面を開き直してから、もう一度押してください。';
        elseif (($_POST['act'] ?? '') === 'visit') {
            $day = (string)($_POST['day'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = date('Y-m-d');
            $db->prepare('INSERT INTO visits (customer_id, day, parts, treatment, minutes, next_plan, memo, who, created_at) VALUES (?,?,?,?,?,?,?,?,?)')->execute(array($id, $day,
                mb_substr(trim((string)($_POST['parts'] ?? '')), 0, 200), mb_substr(trim((string)($_POST['treatment'] ?? '')), 0, 2000), max(0, min(600, (int)($_POST['minutes'] ?? 0))) ?: null,
                mb_substr(trim((string)($_POST['next_plan'] ?? '')), 0, 500), mb_substr(trim((string)($_POST['memo'] ?? '')), 0, 4000), mb_substr(trim((string)($_POST['who'] ?? '')), 0, 30), km_now()));
            $msg = '施術の記録を足しました。';
        } elseif (($_POST['act'] ?? '') === 'info') {
            $db->prepare('UPDATE customers SET name = ?, kana = ?, phone = ?, note = ? WHERE id = ?')->execute(array(mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60) ?: $c['name'],
                mb_substr(trim((string)($_POST['kana'] ?? '')), 0, 60), mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 30), mb_substr(trim((string)($_POST['note'] ?? '')), 0, 2000), $id));
            $msg = 'お客様の情報を直しました。'; $c = km_customer($id);
        }
    }
    $s = $db->prepare('SELECT * FROM visits WHERE customer_id = ? ORDER BY day DESC, id DESC'); $s->execute(array($id)); $visits = $s->fetchAll();
    km_head($c['name'] . ' 様｜Kurage AI 問診カルテ'); km_top('customers');
    echo '<p class="noprint"><a href="' . h(km_u('customers')) . '">← お客様の一覧</a></p>';
    if ($msg) echo '<div class="ok-msg">' . h($msg) . '</div>'; if ($err) echo '<div class="err">' . h($err) . '</div>';
    $age = km_age((string)$c['birth']);
    $info = array_filter(array((string)$c['kana'], $age !== '' ? $age . '歳' : '', (string)$c['phone'], '施術 ' . count($visits) . '回'), 'strlen');
    echo '<div class="card"><h1>' . h($c['name']) . ' 様</h1><p class="mut">' . h(implode('・', $info)) . '</p>' . ($c['note'] ? '<p>' . nl2br(h($c['note'])) . '</p>' : '')
       . '<details class="noprint"><summary class="mut">お客様の情報を直す</summary><form method="post" action="' . h(km_u('customer', array('id' => $id))) . '">' . km_csrf() . '<input type="hidden" name="act" value="info"><div class="two"><div><label class="f">お名前</label><input type="text" name="name" value="' . h($c['name']) . '"></div><div><label class="f">ふりがな</label><input type="text" name="kana" value="' . h($c['kana']) . '"></div></div><label class="f">電話</label><input type="text" name="phone" value="' . h($c['phone']) . '"><label class="f">いつも気をつけること</label><textarea name="note">' . h($c['note']) . '</textarea><div class="row"><button class="btn sm">直す</button></div></form></details></div>';
    echo '<form class="card noprint" method="post" action="' . h(km_u('customer', array('id' => $id))) . '">' . km_csrf() . '<input type="hidden" name="act" value="visit"><h2>今日の施術を記録する</h2>'
       . '<div class="two"><div><label class="f">日付</label><input type="date" name="day" value="' . date('Y-m-d') . '"></div><div><label class="f">時間（分）</label><input type="number" name="minutes" min="0" max="600" placeholder="60"></div></div>'
       . '<label class="f">部位</label><input type="text" name="parts" placeholder="例: 腰・右のお尻"><label class="f">施術の内容</label><textarea name="treatment" placeholder="例: うつ伏せで腰部の手技20分、鍼（腎兪・大腸兪）"></textarea>'
       . '<label class="f">次回の予定・お伝えしたこと</label><input type="text" name="next_plan" placeholder="例: 1週間後。寝る前のストレッチをお伝え"><label class="f">メモ</label><textarea name="memo"></textarea>'
       . '<label class="f">施術者</label><input type="text" name="who" maxlength="30" placeholder="例: 田中"><div class="row"><button class="btn">記録する</button></div></form>';
    echo '<div class="card"><h2>施術の記録</h2>';
    if (!$visits) echo '<p class="mut">まだ記録がありません。</p>';
    foreach ($visits as $v) {
        echo '<div style="border-top:1px solid var(--line);padding:10px 0"><b>' . h(date('Y年n月j日', strtotime($v['day']))) . '</b>' . ($v['minutes'] ? '　' . (int)$v['minutes'] . '分' : '') . ($v['who'] ? '　' . h($v['who']) : '') . ($v['intake_id'] ? '　<a class="mut" href="' . h(km_u('view', array('id' => $v['intake_id']))) . '">問診 ' . (int)$v['intake_id'] . '</a>' : '')
           . ($v['parts'] ? '<p>部位: ' . h($v['parts']) . '</p>' : '') . ($v['treatment'] ? '<p>' . nl2br(h($v['treatment'])) . '</p>' : '') . ($v['next_plan'] ? '<p class="mut">次回: ' . h($v['next_plan']) . '</p>' : '') . ($v['memo'] ? '<p style="white-space:pre-wrap;font-size:14px">' . h($v['memo']) . '</p>' : '') . '</div>';
    }
    echo '</div>';
    km_foot();
}

/* ================= AI（MCP）の窓口（読むだけ） ================= */
function km_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $tok = (string)preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    if (KM_API_TOKEN === '' || !hash_equals((string)KM_API_TOKEN, $tok)) { http_response_code(401); echo json_encode(array('error' => 'unauthorized')); return; }
    $req = json_decode((string)file_get_contents('php://input'), true) ?: array(); $id = $req['id'] ?? null; $m = (string)($req['method'] ?? '');
    $out = function ($result) use ($id) { echo json_encode(array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result), JSON_UNESCAPED_UNICODE); };
    if ($m === 'initialize') { $out(array('protocolVersion' => '2025-03-26', 'capabilities' => array('tools' => new stdClass()), 'serverInfo' => array('name' => 'kmonshin', 'version' => '1.0'))); return; }
    if ($m === 'notifications/initialized') { http_response_code(202); return; }
    if ($m === 'tools/list') { $out(array('tools' => array(
        array('name' => 'list_intakes', 'description' => 'その日に届いた問診の一覧（番号・時刻・問診票・状態）。お名前は返さない。', 'inputSchema' => array('type' => 'object', 'properties' => array('day' => array('type' => 'string', 'description' => 'YYYY-MM-DD。省くと今日')))),
        array('name' => 'get_intake', 'description' => '問診1件の答えとカルテの下書き（読むだけ）。', 'inputSchema' => array('type' => 'object', 'properties' => array('id' => array('type' => 'integer')), 'required' => array('id'))),
    ))); return; }
    if ($m === 'tools/call') {
        $n = (string)($req['params']['name'] ?? ''); $args = (array)($req['params']['arguments'] ?? array()); $forms = km_forms();
        if ($n === 'list_intakes') {
            $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($args['day'] ?? '')) ? (string)$args['day'] : date('Y-m-d');
            $s = km_db()->prepare('SELECT id, form, created_at, status FROM intakes WHERE substr(created_at,1,10) = ? ORDER BY id'); $s->execute(array($day));
            $r = array_map(function ($x) use ($forms) { return array('id' => (int)$x['id'], 'at' => $x['created_at'], 'form' => $forms[$x['form']]['title'] ?? $x['form'], 'status' => $x['status']); }, $s->fetchAll());
        } elseif ($n === 'get_intake') {
            $row = km_intake((int)($args['id'] ?? 0)); $r = null;
            if ($row) { $a = json_decode((string)$row['answers'], true) ?: array(); $f = $forms[$row['form']] ?? array('q' => array());
                $r = array('id' => (int)$row['id'], 'at' => $row['created_at'], 'answers' => array_map(function ($l) { return array('q' => $l[0], 'a' => $l[1]); }, km_answer_lines($f, $a, true)), 'draft' => $row['draft'], 'status' => $row['status']); }
        } else { echo json_encode(array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => -32601, 'message' => 'unknown tool'))); return; }
        $out(array('content' => array(array('type' => 'text', 'text' => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))))); return;
    }
    echo json_encode(array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => -32601, 'message' => 'method not found')));
}

/* ================= デモの見本 ================= */
function km_demo_seed(PDO $db): void
{
    $at = date('Y-m-d') . ' 09:12:00';
    $a = array('name' => '見本 太郎', 'kana' => 'みほん たろう', 'birth' => '1968-04-02', 'sex' => '男性', 'chief' => 'おとといの夜から熱があり、のどが痛い。せきも出て夜に目が覚める。',
        'since' => '2〜3日前', 'symptoms' => '熱、せき、のどの痛み、だるさ', 'temp' => '38.1', 'pain' => '5', 'history' => '高血圧', 'meds' => '血圧の薬（名前は分からない）', 'allergy' => 'ない');
    $db->prepare('INSERT INTO intakes (form, created_at, name, answers) VALUES (?,?,?,?)')->execute(array('naika', $at, $a['name'], json_encode($a, JSON_UNESCAPED_UNICODE)));
    if (in_array('seitai', (array)KM_FORMS, true)) {
        $b = array('name' => '見本 花子', 'kana' => 'みほん はなこ', 'birth' => '1975-11-20', 'sex' => '女性', 'parts' => '腰、お尻', 'chief' => '朝起きると腰が重く、前かがみで右のお尻のあたりまで痛む。',
            'since' => '1週間くらい前', 'trigger' => '仕事・家事（庭の草取り）', 'pain' => '6', 'worse' => '朝起きたとき、前かがみ、座っているとき', 'numb' => 'ない', 'hospital' => '通っていない', 'care' => '強く押されるのが苦手', 'goal' => '旅行までに楽に歩けるようになりたい');
        $db->prepare('INSERT INTO intakes (form, created_at, name, answers) VALUES (?,?,?,?)')->execute(array('seitai', date('Y-m-d') . ' 09:40:00', $b['name'], json_encode($b, JSON_UNESCAPED_UNICODE)));
    }
}
