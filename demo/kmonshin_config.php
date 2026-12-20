<?php
/** デモ（https://proto.exbridge.jp/kmonshin/）の設定。架空の医院。訪問者ごとに別の見本データを作り、2日で消す。
 *  AI は当社サーバーの gemma4 の共通の中継（kaima/relay・:18343）。合言葉は deploy_demo.sh が kaima/.env から入れる（リポジトリに置かない）。
 *  ORCA は日本医師会の公式お試しサーバ（ID とパスワードは「日レセを体験」のページに公開されているもの。架空の試験データだけが入っている）。 */
define('KM_ORG_NAME', 'くらげ診療所・くらげ治療院（デモ）');
define('KM_DEMO', true);
define('KM_SEJUTSU', true);
define('KM_API_BASE', 'http://exbridge.ddns.net:18343/v1');
define('KM_API_KEY', '__KM_API_KEY__');
define('KM_MODEL', 'gemma4:12b-it-qat');
define('KM_ORCA_URL', 'https://weborca-trial.orca.med.or.jp/api');
define('KM_ORCA_USER', 'trial');
define('KM_ORCA_PASS', 'weborcatrial');
