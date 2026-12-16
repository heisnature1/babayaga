<?php
/** Generated initials avatar (SVG) so every gamer has a picture. */
$n = preg_replace('/[^A-Za-z0-9_]/', '', $_GET['n'] ?? '?') ?: '?';
$h = crc32($n);
$pal = [['#F5B70A', '#8B3DFF'], ['#1EA7FF', '#8B3DFF'], ['#ff3b5c', '#F5B70A'], ['#19d27c', '#1EA7FF'], ['#8B3DFF', '#ff3b5c'], ['#00E0FF', '#0047FF']];
[$a, $b] = $pal[$h % count($pal)];
$ini = strtoupper(substr($n, 0, 2));
header('Content-Type: image/svg+xml');
header('Cache-Control: public, max-age=86400');
echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $a . '"/><stop offset="1" stop-color="' . $b . '"/></linearGradient></defs>'
   . '<rect width="100" height="100" fill="#0c0c14"/><circle cx="50" cy="50" r="46" fill="url(#g)" opacity=".9"/>'
   . '<path d="M50 14 30 30v8l20-12 20 12v-8z" fill="#000" opacity=".25"/>'
   . '<text x="50" y="64" font-family="Impact,Arial Black,sans-serif" font-size="38" text-anchor="middle" fill="#fff">' . htmlspecialchars($ini) . '</text></svg>';
