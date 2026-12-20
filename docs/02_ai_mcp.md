# AI（MCP）から問診を読む

設定に `KM_API_TOKEN`（長い合言葉）を書くと、Claude などの AI から問診を読む窓口が開きます。読むだけで、問診や下書きは変えられません。合言葉が空のときは、窓口は閉じています（401）。

## 足し方（Claude Code）

```
claude mcp add --transport http kmonshin "https://（置いた場所）/kmonshin.php?api=mcp" --header "Authorization: Bearer （KM_API_TOKEN）"
```

## 道具

- `list_intakes`: その日に届いた問診の一覧（番号・時刻・問診票・状態）。お名前は返しません。`day`（YYYY-MM-DD）を省くと今日
- `get_intake`: 問診1件の答え（お名前を含む）とカルテの下書き。`id` を渡します

患者さんの情報を AI に渡すことになるので、使う AI がどこで動いているか（院内か、外のサービスか）を確かめてから開いてください。
