<?php
// デモのトップ：Kurage AI 問診カルテ の説明。問診と院内の画面は kmonshin.php
$url = 'https://proto.exbridge.jp/kmonshin/';
$store = 'https://kappstore.exbridge.jp/app.php?id=8a3d46a915b809f3';
$book = 'https://www.exdirect.net/mind/dicom-denshi-karte';
$title = 'AI問診システム｜スマホの問診を院内のAIがカルテの下書きに（Kurage AI 問診カルテ）';
$desc = '患者さんがスマホで問診に答えると、院内で動く AI が、カルテに貼れる下書き（SOAP の形）にまとめるシステムのデモです。病名や治療の提案は書かず、A と P は医師が書きます。ORCA の患者番号での照合、整体院・鍼灸院の施術の記録にも対応します。';
$share = '【Kurage AI 問診カルテ】スマホの問診を、院内で動く AI がカルテの下書き（SOAP）にまとめるシステムのデモ。病名や治療の提案は書かず、ORCA の患者番号での照合、整体・鍼灸の施術の記録にも対応。';
$faq = array(
    array('AI が診断をするのですか？', 'しません。AI が書くのは、患者さんが問診に書いたことのまとめ（S）と、答えが空いている・あいまいな点の確認の質問だけです。病名や病名の候補、原因の推測、治療・施術・薬の提案は書かせていません。A（評価）と P（計画）は空欄のまま、医師・施術者が書きます。AI の文に「疑い」「可能性」などの言葉が出たときは、画面で知らせます。'),
    array('医療機器ですか？', 'このシステムは、問診の答えを整理して記録の下書きを作るものとして作っており、医療機器の承認・認証は受けていません。厚生労働省のガイドラインでは、プログラムが医療機器に当たるかは、使用目的と表示などで判断するとされています。診断に使う使い方はしないでください。'),
    array('患者さんの情報は、どこに置かれますか？', '医院・治療院のサーバー（院内のパソコンやレンタルサーバー）に置いた PHP と SQLite のファイルに入ります。AI も院内のパソコンで動かす形（Ollama など）にでき、その場合は問診の内容が外のクラウドに出ません。デモだけは、当社のサーバーの AI を使っています。'),
    array('いまの電子カルテと一緒に使えますか？', '使えます。下書きは文字なので、「コピーする」を押して、お使いの電子カルテ（紙カルテなら印刷）に貼ります。電子カルテの種類は問いません。'),
    array('ORCA とはつながりますか？', '設定で ORCA（日医標準レセプトソフト）の API の口を入れると、問診の画面で患者番号を入れて、ORCA の患者の名前・生年月日・最終来院日を読み、問診の方と同じかを確かめられます。ORCA からは読むだけで、ORCA の中身は変えません。デモは日本医師会の公式お試しサーバ（架空の試験データ）につないでいます。'),
    array('整体院・鍼灸院でも使えますか？', '使えます。整体・鍼灸の問診票（つらいところ・きっかけ・つらくなるとき・施術で気をつけてほしいこと）があり、設定で、お客様の台帳と施術の記録（部位・施術の内容・次回の予定）を使えます。問診の下書きを、そのまま1回目の施術の記録に入れられます。'),
    array('問診票の項目は変えられますか？', '変えられます。問診票は PHP の中の一覧（項目名・選び方・必須かどうか）で決めているので、科や院の流れに合わせて足したり減らしたりできます。導入のときに一緒に直すこともできます。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage AI 問診カルテ', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'kmonshin-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage AI 問診カルテ', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kmonshin-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kmonshin-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#0a7f8a;--bd:#075a63;--ink:#12202f;--mut:#5d6b7a;--line:#dbe5e9;--paper:#f4f8f9}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e1f3f4;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #b9c7d2}
.pshare .btn.xb{background:#12202f;color:#fff;border-color:#12202f}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(18,32,47,.04);min-width:0}
.card h3{margin:0 0 6px;font-size:17px}.card p{margin:0;font-size:15px;color:#33454f}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e1f3f4;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
pre.soap{white-space:pre-wrap;background:#f7fafb;border:1px solid var(--line);border-radius:12px;padding:14px;font-family:inherit;font-size:14.5px;line-height:1.75;margin:8px 0 0}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#33454f}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage AI 問診カルテ</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">診療所・整体院・鍼灸院に</span>
    <h1>スマホの問診を、院内の AI がカルテの下書きに。</h1>
    <p class="lead">患者さんが待合でスマホから問診に答えると、院内の画面に届きます。「AI で下書きを作る」を押すと、問診の答えをカルテの S（患者さんの訴え）にまとめ、答えのない点を確認の質問にして挙げます。病名や治療の提案は書きません。A と P は医師・施術者が書きます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kmonshin'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kmonshin') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kmonshin.php?p=list">院内の画面を開く</a><a class="btn ghost" href="kmonshin.php">患者さんの画面（問診）を開く</a></div>
    <p class="hint">デモの医院は「くらげ診療所・くらげ治療院」です。見本の問診が2件（内科・整体）入っています。院内の画面で見本を開き、「AI で下書きを作る」を押して試せます。「問診の QR」をスマホで読むと、スマホから問診に答えた分も同じ画面に届きます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">患者さん</span><h3>スマホで問診に答える</h3><p>受付の QR コードを読んで答えます。アプリはいりません。内科の問診票と、整体・鍼灸の問診票があります。答えると受付番号が出ます。</p></div>
  <div class="card"><span class="tag">院内</span><h3>AI がカルテの下書き（SOAP）に</h3><p>問診の答えを S にまとめ、答えが空いている・あいまいな点を確認の質問にします。A と P は空欄のまま。直してから「コピーする」で、お使いの電子カルテに貼ります。</p></div>
  <div class="card"><span class="tag">院内</span><h3>推測の言葉に気づく</h3><p>AI には病名・原因の推測・治療や施術の提案を書かせません。それでも「疑い」「可能性」などの言葉が出たときは、画面で知らせます。</p></div>
  <div class="card"><span class="tag">ORCA</span><h3>ORCA の患者番号で照合</h3><p>設定すると、患者番号を入れて ORCA の患者の名前・生年月日・最終来院日を読み、問診の方と同じかを確かめられます。ORCA からは読むだけです。</p></div>
  <div class="card"><span class="tag">整体・鍼灸</span><h3>お客様の台帳と施術の記録</h3><p>問診の下書きを、そのまま1回目の施術の記録に。2回目からは、部位・施術の内容・時間・次回の予定を記録して、施術の流れを追えます。</p></div>
  <div class="card"><span class="tag">AI</span><h3>院内で AI を動かせる</h3><p>AI の口は Ollama などの OpenAI 互換。院内のパソコンで AI を動かせば、問診の内容が外のクラウドに出ません。Claude などの AI から問診を読む窓口（MCP・読むだけ）もあります。</p></div>
</div></section>

<section><h2>下書きの例</h2><div class="card">
<p>デモの整体の問診（腰とひざ）から、AI が作った下書きです。S は患者さんが書いたことだけ、A と P は空欄です。</p>
<pre class="soap">S）腰とひざに痛みあり。階段を下りる際にひざが痛む。腰の重みも感じている。症状は1か月前から出現。歩行時に症状が悪化する。整形外科を受診し湿布を使用中。うつ伏せ姿勢の継続に苦痛あり。
O）つらさ・痛みの強さ 5/10（本人の申告）。（所見は施術者が記入）
A）（施術者が記入）
P）（施術者が記入）

確認したい点:
・階段を下りる時以外に、ひざが痛む動作はありますか？
・腰の重みは、どのような時に強く感じますか？
・うつ伏せが苦しいのは、どのくらいの時間からですか？</pre>
<p class="hint">当社のサーバーの gemma4（12B）で作った例です。同じ問診でも、作るたびに言い回しは少し変わります。</p></div></section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>QR を受付に置く</h3><p>院内の画面の「問診の QR」を印刷して、受付や待合に置きます。</p></div>
  <div class="card"><h3>患者さんが答える</h3><p>待っている間にスマホで答えると、院内の「届いた問診」に入ります。</p></div>
  <div class="card"><h3>下書きを直して貼る</h3><p>「AI で下書きを作る」→ 読んで直す → コピーしてカルテへ。整体・鍼灸なら、施術の記録へ入れます。</p></div>
</div></section>

<section><h2>できないこと・しないこと</h2><div class="grid2">
  <div class="card rule"><h3>診断や治療の判断はしません</h3><p>病名・病名の候補・緊急かどうかの判断・治療や施術や薬の提案はしません。問診の答えを整理して、記録の下書きを作るところまでです。医療機器の承認・認証は受けていません。</p></div>
  <div class="card rule"><h3>保険の請求（レセプト）はしません</h3><p>会計や保険の請求は、ORCA などのレセコンで行ってください。ORCA とは、患者の情報を読むだけでつながります。</p></div>
</div></section>

<section><h2>もとになった本</h2><div class="card">
<p>医師が自分で作る DICOM ビューアとオープンソースの電子カルテ（OpenDolphin・OpenOcean・OceanMini）、ORCA との連携と CLAIM の廃止、手元で動く AI の使い方を調べてまとめた電子書籍『医師が作るDICOMビューアと電子カルテ』の第4部「AI 時代の医療の個人開発」の考え方を、当社がシステムにしたものです。</p>
<p class="btns" style="margin-top:10px"><a class="btn ghost" href="<?= e($book) ?>#ref=kmonshin-demo">本の紹介ページを見る</a></p></div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自院で使いたい方へ</h2>
<p>PHP が動くサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。問診票の項目の直し、院内での AI の動かし方、ORCA との接続までご相談いただけます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><a class="btn" href="<?= e($store) ?>#ref=kmonshin-demo">導入版を見る</a><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=kmonshin-demo&amp;subject=<?= rawurlencode('「Kurage AI 問診カルテ」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
