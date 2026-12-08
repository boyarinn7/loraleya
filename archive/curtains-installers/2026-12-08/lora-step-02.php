<?php
/** LoraLeya staging-only package 02. Delete installer after visual verification. */
require_once __DIR__ . '/wp-load.php';
nocache_headers();
if (!is_user_logged_in() || !current_user_can('manage_options') || !current_user_can('edit_themes')) {
    status_header(403); exit('Forbidden: log in to the test WordPress as administrator.');
}
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
function ll02_assert($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function ll02_hash($path) { clearstatcache(true, $path); return hash_file('sha256', $path); }
function ll02_stage($dir, $bytes, $mode) {
    $tmp = tempnam($dir, '.lora02-');
    ll02_assert($tmp && dirname($tmp) === $dir, 'Cannot create temporary file');
    try {
        ll02_assert(file_put_contents($tmp, $bytes, LOCK_EX) === strlen($bytes), 'Temporary file write failed');
        ll02_assert(chmod($tmp, $mode & 0777), 'Cannot preserve file permissions');
        ll02_assert(ll02_hash($tmp) === hash('sha256', $bytes), 'Temporary file verification failed');
        return $tmp;
    } catch (Throwable $e) { @unlink($tmp); throw $e; }
}
function ll02_pair($path, $prod) {
    clearstatcache(true);
    ll02_assert(is_file($path) && !is_link($path) && realpath($path) === $path && is_file($prod), 'Unexpected theme file path');
    $s = stat($path); $p = stat($prod);
    ll02_assert($s && $p && ($s['dev'] !== $p['dev'] || $s['ino'] !== $p['ino']) && realpath($prod) !== $path, 'Test and production candidate are not physically separate');
    ll02_assert(is_writable($path) && is_writable(dirname($path)), 'Test theme file not writable');
    return $s;
}
function ll02_patch($bytes, $spec, $target) {
    $ops = $target === 'after' ? $spec['ops'] : array_reverse($spec['ops']);
    foreach ($ops as $op) {
        $from = base64_decode($op[$target === 'after' ? 0 : 1], true);
        $to = base64_decode($op[$target === 'after' ? 1 : 0], true);
        ll02_assert(is_string($from) && is_string($to) && substr_count($bytes, $from) === 1, 'Patch anchor mismatch');
        $bytes = str_replace($from, $to, $bytes);
    }
    ll02_assert(hash('sha256', $bytes) === $spec[$target], 'Computed source hash mismatch');
    return $bytes;
}
$specs = json_decode(<<<'META'
{"front-page.php": {"before": "714a8bc9d9f8cec567646fcfddbf8fde99aaaba6d2550d5d3fef4ecaa67e2904", "after": "0c6fc78dc28dd2cb6512b0e91c386755534462f1b62ea4c1cf2b2b840675259c", "ops": [["Z2V0X2hlYWRlcigpOw0KPz4=", "JGxsMDJfaXRlbXMgPSBbDQogICAgJ3BvcnRlcnknID0+IFsn0J/QvtGA0YLRjNC10YDRiycsICfQn9C70L7RgtC90YvQtSDRiNGC0L7RgNGLJ10sDQogICAgJ3R5dWwnID0+IFsn0KLRjtC70YwnLCAn0JvRkdCz0LrQuNC1INC/0YDQvtC30YDQsNGH0L3Ri9C1INGC0LrQsNC90LgnXSwNCiAgICAna29tcGxla3R5JyA9PiBbJ9Ca0L7QvNC/0LvQtdC60YLRiycsICfQodC+0YfQtdGC0LDQvdC40Y8g0YjRgtC+0YAg0Lgg0YLRjtC70Y8nXSwNCiAgICAnaW5kaXZpZHVhbG5vJyA9PiBbJ9CY0L3QtNC40LLQuNC00YPQsNC70YzQvdGL0Lkg0L/QvtGI0LjQsicsICfQoNC10YjQtdC90LjQtSDQv9C+0LQg0LLQsNGI0Lgg0YDQsNC30LzQtdGA0YsnXSwNCl07DQokbGwwMl9wYWdlX3VybCA9IGFkZF9xdWVyeV9hcmcoJ2xvcmFfY3VydGFpbnMnLCAnMScsIGhvbWVfdXJsKCcvJykpOw0KJGxsMDJfcHJldmlldyA9IGlzX2Zyb250X3BhZ2UoKSAmJiBpc3NldCgkX0dFVFsnbG9yYV9jdXJ0YWlucyddKSAmJiAkX0dFVFsnbG9yYV9jdXJ0YWlucyddID09PSAnMSc7DQppZiAoJGxsMDJfcHJldmlldykgew0KICAgIGlmICghaGVhZGVyc19zZW50KCkpIHsgaGVhZGVyKCdYLVJvYm90cy1UYWc6IG5vaW5kZXgsIG5vZm9sbG93JywgdHJ1ZSk7IH0NCiAgICBhZGRfZmlsdGVyKCd3cF9yb2JvdHMnLCBzdGF0aWMgZnVuY3Rpb24gKCRyb2JvdHMpIHsgdW5zZXQoJHJvYm90c1snaW5kZXgnXSwgJHJvYm90c1snZm9sbG93J10pOyAkcm9ib3RzWydub2luZGV4J10gPSB0cnVlOyAkcm9ib3RzWydub2ZvbGxvdyddID0gdHJ1ZTsgcmV0dXJuICRyb2JvdHM7IH0pOw0KICAgIGFkZF9maWx0ZXIoJ3ByZV9nZXRfZG9jdW1lbnRfdGl0bGUnLCBzdGF0aWMgZnVuY3Rpb24gKCkgeyByZXR1cm4gJ9Co0YLQvtGA0Ysg0Lgg0YLRjtC70Ywg4oCUIExvcmFMZXlhJzsgfSk7DQp9DQpnZXRfaGVhZGVyKCk7DQppZiAoJGxsMDJfcHJldmlldykgOg0KPz4NCjxzdHlsZT4NCi5sbC1jdXJ0YWluLXBob3Rve2Rpc3BsYXk6ZmxleDthbGlnbi1pdGVtczpjZW50ZXI7anVzdGlmeS1jb250ZW50OmNlbnRlcjthc3BlY3QtcmF0aW86NC8zO21pbi1oZWlnaHQ6MTEwcHg7YmFja2dyb3VuZDpsaW5lYXItZ3JhZGllbnQoMTMwZGVnLCMzMDJiMjIsIzFhMTkxNyk7Ym9yZGVyOjFweCBzb2xpZCByZ2JhKDE5NywxNjUsOTAsLjE4KTtjb2xvcjojYzVhNTVhO2ZvbnQtc2l6ZTouNzJyZW07bGV0dGVyLXNwYWNpbmc6LjFlbTt0ZXh0LWFsaWduOmNlbnRlcjtwYWRkaW5nOjFyZW19DQojY3VydGFpbnMsLmxsLWN1cnRhaW4tc2VjdGlvbntzY3JvbGwtbWFyZ2luLXRvcDoxMDBweH0NCi5sbC1jdXJ0YWluLXBhZ2V7cGFkZGluZy10b3A6MTIwcHh9LmxsLWN1cnRhaW4tcGFnZSAubGwtY3VydGFpbi1zZWN0aW9ue2Rpc3BsYXk6Z3JpZDtncmlkLXRlbXBsYXRlLWNvbHVtbnM6MWZyIDFmcjtnYXA6MnJlbTthbGlnbi1pdGVtczpjZW50ZXI7Ym9yZGVyLXRvcDoxcHggc29saWQgcmdiYSgxOTcsMTY1LDkwLC4yKTtwYWRkaW5nOjNyZW0gMH0ubGwtY3VydGFpbi1wYWdlIC5sbC1jdXJ0YWluLXNlY3Rpb24gaDJ7bWFyZ2luLWJvdHRvbToxcmVtfS5sbC1jdXJ0YWluLXBhZ2UgLmxsLWN1cnRhaW4tc2VjdGlvbiAubGwtY3VydGFpbi1waG90b3ttaW4taGVpZ2h0OjIxMHB4fS5sbC1jdXJ0YWluLXBhZ2UgLmxsLWN1cnRhaW4tanVtcHtkaXNwbGF5OmZsZXg7ZmxleC13cmFwOndyYXA7Z2FwOi43cmVtO21hcmdpbjoycmVtIDB9LmxsLWN1cnRhaW4tcGFnZSAubGwtY3VydGFpbi1qdW1wIGF7cGFkZGluZzouNXJlbSAuOHJlbTtib3JkZXI6MXB4IHNvbGlkICM4YTdhNGE7Y29sb3I6I2Q0YmM3Y30NCkBtZWRpYShtYXgtd2lkdGg6NjQwcHgpey5sbC1jdXJ0YWluLXBhZ2UgLmxsLWN1cnRhaW4tc2VjdGlvbntncmlkLXRlbXBsYXRlLWNvbHVtbnM6MWZyO2dhcDoxcmVtO3BhZGRpbmc6MnJlbSAwfS5sbC1jdXJ0YWluLXBhZ2V7cGFkZGluZy10b3A6OTBweH19DQo8L3N0eWxlPg0KPHNlY3Rpb24gY2xhc3M9InNlY3Rpb24gbGwtY3VydGFpbi1wYWdlIj4NCiAgICA8ZGl2IGNsYXNzPSJjb250YWluZXIiPg0KICAgICAgICA8YSBocmVmPSI8P3BocCBlY2hvIGVzY191cmwoaG9tZV91cmwoJy8jY3VydGFpbnMnKSk7ID8+Ij7ihpAg0J3QsCDQs9C70LDQstC90YPRjjwvYT4NCiAgICAgICAgPGRpdiBjbGFzcz0iZXllYnJvdyIgc3R5bGU9Im1hcmdpbi10b3A6MnJlbSI+0KLQtdC60YHRgtC40LvRjCDQtNC70Y8g0L7QutC+0L08L2Rpdj4NCiAgICAgICAgPGgxPtCo0YLQvtGA0Ysg0Lgg0YLRjtC70Yw8L2gxPg0KICAgICAgICA8cCBjbGFzcz0ic2VjdGlvbi1kZXNjIj7QktGL0LHQtdGA0LjRgtC1INC90LDQv9GA0LDQstC70LXQvdC40LUuINCU0LXQvNC+0L3RgdGC0YDQsNGG0LjQvtC90L3QsNGPINGB0YLRgNCw0L3QuNGG0LA6INGE0L7RgtC+0LPRgNCw0YTQuNC4LCDQsNGB0YHQvtGA0YLQuNC80LXQvdGCINC4INGG0LXQvdGLINGD0YLQvtGH0L3Rj9GO0YLRgdGPLjwvcD4NCiAgICAgICAgPG5hdiBjbGFzcz0ibGwtY3VydGFpbi1qdW1wIiBhcmlhLWxhYmVsPSLQoNCw0LfQtNC10LvRiyDRiNGC0L7RgCI+DQogICAgICAgIDw/cGhwIGZvcmVhY2ggKCRsbDAyX2l0ZW1zIGFzICRsbDAyX2lkID0+ICRsbDAyX2l0ZW0pIDogPz4NCiAgICAgICAgICAgIDxhIGhyZWY9IiM8P3BocCBlY2hvIGVzY19hdHRyKCRsbDAyX2lkKTsgPz4iPjw/cGhwIGVjaG8gZXNjX2h0bWwoJGxsMDJfaXRlbVswXSk7ID8+PC9hPg0KICAgICAgICA8P3BocCBlbmRmb3JlYWNoOyA/Pg0KICAgICAgICA8L25hdj4NCiAgICAgICAgPD9waHAgZm9yZWFjaCAoJGxsMDJfaXRlbXMgYXMgJGxsMDJfaWQgPT4gJGxsMDJfaXRlbSkgOiA/Pg0KICAgICAgICA8c2VjdGlvbiBjbGFzcz0ibGwtY3VydGFpbi1zZWN0aW9uIiBpZD0iPD9waHAgZWNobyBlc2NfYXR0cigkbGwwMl9pZCk7ID8+Ij4NCiAgICAgICAgICAgIDxkaXYgY2xhc3M9ImxsLWN1cnRhaW4tcGhvdG8iIGFyaWEtaGlkZGVuPSJ0cnVlIj7QnNC10YHRgtC+INC00LvRjyDRhNC+0YLQvjwvZGl2Pg0KICAgICAgICAgICAgPGRpdj48aDI+PD9waHAgZWNobyBlc2NfaHRtbCgkbGwwMl9pdGVtWzBdKTsgPz48L2gyPg0KICAgICAgICAgICAgPHA+PD9waHAgZWNobyBlc2NfaHRtbCgkbGwwMl9pdGVtWzFdKTsgPz48L3A+DQogICAgICAgICAgICA8cD7QmtCw0YDRgtC+0YfQutC4INC40LfQtNC10LvQuNC5INCx0YPQtNGD0YIg0LTQvtCx0LDQstC70LXQvdGLINC/0L7RgdC70LUg0YHQvtCz0LvQsNGB0L7QstCw0L3QuNGPINCw0YHRgdC+0YDRgtC40LzQtdC90YLQsC48L3A+PC9kaXY+DQogICAgICAgIDwvc2VjdGlvbj4NCiAgICAgICAgPD9waHAgZW5kZm9yZWFjaDsgPz4NCiAgICA8L2Rpdj4NCjwvc2VjdGlvbj4NCjw/cGhwIGdldF9mb290ZXIoKTsgcmV0dXJuOyBlbmRpZjsgPz4="], ["PCEtLSBCUkFORCAtLT4=", "PCEtLSBMT1JBMDIgQ1VSVEFJTlMgUFJFVklFVyAtLT4NCjxzdHlsZT4NCi5sbC1jdXJ0YWluLXBob3Rve2Rpc3BsYXk6ZmxleDthbGlnbi1pdGVtczpjZW50ZXI7anVzdGlmeS1jb250ZW50OmNlbnRlcjthc3BlY3QtcmF0aW86NC8zO21pbi1oZWlnaHQ6MTEwcHg7YmFja2dyb3VuZDpsaW5lYXItZ3JhZGllbnQoMTMwZGVnLCMzMDJiMjIsIzFhMTkxNyk7Ym9yZGVyOjFweCBzb2xpZCByZ2JhKDE5NywxNjUsOTAsLjE4KTtjb2xvcjojYzVhNTVhO2ZvbnQtc2l6ZTouNzJyZW07bGV0dGVyLXNwYWNpbmc6LjFlbTt0ZXh0LWFsaWduOmNlbnRlcjtwYWRkaW5nOjFyZW19DQojY3VydGFpbnMsLmxsLWN1cnRhaW4tc2VjdGlvbntzY3JvbGwtbWFyZ2luLXRvcDoxMDBweH0NCi5sbC1jdXJ0YWluLXBhZ2V7cGFkZGluZy10b3A6MTIwcHh9LmxsLWN1cnRhaW4tcGFnZSAubGwtY3VydGFpbi1zZWN0aW9ue2Rpc3BsYXk6Z3JpZDtncmlkLXRlbXBsYXRlLWNvbHVtbnM6MWZyIDFmcjtnYXA6MnJlbTthbGlnbi1pdGVtczpjZW50ZXI7Ym9yZGVyLXRvcDoxcHggc29saWQgcmdiYSgxOTcsMTY1LDkwLC4yKTtwYWRkaW5nOjNyZW0gMH0ubGwtY3VydGFpbi1wYWdlIC5sbC1jdXJ0YWluLXNlY3Rpb24gaDJ7bWFyZ2luLWJvdHRvbToxcmVtfS5sbC1jdXJ0YWluLXBhZ2UgLmxsLWN1cnRhaW4tc2VjdGlvbiAubGwtY3VydGFpbi1waG90b3ttaW4taGVpZ2h0OjIxMHB4fS5sbC1jdXJ0YWluLXBhZ2UgLmxsLWN1cnRhaW4tanVtcHtkaXNwbGF5OmZsZXg7ZmxleC13cmFwOndyYXA7Z2FwOi43cmVtO21hcmdpbjoycmVtIDB9LmxsLWN1cnRhaW4tcGFnZSAubGwtY3VydGFpbi1qdW1wIGF7cGFkZGluZzouNXJlbSAuOHJlbTtib3JkZXI6MXB4IHNvbGlkICM4YTdhNGE7Y29sb3I6I2Q0YmM3Y30NCkBtZWRpYShtYXgtd2lkdGg6NjQwcHgpey5sbC1jdXJ0YWluLXBhZ2UgLmxsLWN1cnRhaW4tc2VjdGlvbntncmlkLXRlbXBsYXRlLWNvbHVtbnM6MWZyO2dhcDoxcmVtO3BhZGRpbmc6MnJlbSAwfS5sbC1jdXJ0YWluLXBhZ2V7cGFkZGluZy10b3A6OTBweH19DQo8L3N0eWxlPg0KPHNlY3Rpb24gY2xhc3M9InNlY3Rpb24iIGlkPSJjdXJ0YWlucyI+DQogICAgPGRpdiBjbGFzcz0iY29udGFpbmVyIj4NCiAgICAgICAgPGRpdiBjbGFzcz0iZXllYnJvdyI+0KLQtdC60YHRgtC40LvRjCDQtNC70Y8g0L7QutC+0L08L2Rpdj4NCiAgICAgICAgPGgyPtCo0YLQvtGA0Ysg0Lgg0YLRjtC70Yw8L2gyPg0KICAgICAgICA8cCBjbGFzcz0ic2VjdGlvbi1kZXNjIj7QktGL0LHQtdGA0LjRgtC1INC90LDQv9GA0LDQstC70LXQvdC40LUg0LTQu9GPINC+0YTQvtGA0LzQu9C10L3QuNGPINCy0LDRiNC40YUg0L7QutC+0L0uPC9wPg0KICAgICAgICA8ZGl2IGNsYXNzPSJwcm9kdWN0cy1zdHJpcCI+DQogICAgICAgICAgICA8P3BocCBmb3JlYWNoICgkbGwwMl9pdGVtcyBhcyAkbGwwMl9pZCA9PiAkbGwwMl9pdGVtKSA6ID8+DQogICAgICAgICAgICA8YSBocmVmPSI8P3BocCBlY2hvIGVzY191cmwoJGxsMDJfcGFnZV91cmwgLiAnIycgLiAkbGwwMl9pZCk7ID8+IiBjbGFzcz0icHJvZHVjdC1wcmV2aWV3Ij4NCiAgICAgICAgICAgICAgICA8ZGl2IGNsYXNzPSJsbC1jdXJ0YWluLXBob3RvIiBhcmlhLWhpZGRlbj0idHJ1ZSI+0JzQtdGB0YLQviDQtNC70Y8g0YTQvtGC0L48L2Rpdj4NCiAgICAgICAgICAgICAgICA8ZGl2IGNsYXNzPSJwcm9kdWN0LXByZXZpZXdfX3RleHQiPg0KICAgICAgICAgICAgICAgICAgICA8ZGl2IGNsYXNzPSJwcm9kdWN0LXByZXZpZXdfX2xhYmVsIj48P3BocCBlY2hvIGVzY19odG1sKCRsbDAyX2l0ZW1bMF0pOyA/PjwvZGl2Pg0KICAgICAgICAgICAgICAgICAgICA8ZGl2IGNsYXNzPSJwcm9kdWN0LXByZXZpZXdfX3NpemUiPjw/cGhwIGVjaG8gZXNjX2h0bWwoJGxsMDJfaXRlbVsxXSk7ID8+PC9kaXY+DQogICAgICAgICAgICAgICAgPC9kaXY+DQogICAgICAgICAgICA8L2E+DQogICAgICAgICAgICA8P3BocCBlbmRmb3JlYWNoOyA/Pg0KICAgICAgICA8L2Rpdj4NCiAgICA8L2Rpdj4NCjwvc2VjdGlvbj4NCg0KPCEtLSBCUkFORCAtLT4="]]}, "header.php": {"before": "376ee9166b7b740d7f1865c0a8df9fb890dfea795bb00109884e3bdd070d54b1", "after": "67270262789867f296f8fa7dd33667946757f37fa1cbcc052bdf6526fd5206e9", "ops": [["DQogICAgICAgIDxhIGhyZWY9Ijw/cGhwIGVjaG8gaG9tZV91cmwoJy8jcGFsZXR0ZScpOyA/PiIgY2xhc3M9Ijw/cGhwIGVjaG8gJGlzX3BhbGV0dGUgPyAnY3VycmVudC1tZW51LWl0ZW0nIDogJyc7ID8+Ij7Qn9Cw0LvQuNGC0YDQsDwvYT4NCg==", "DQogICAgICAgIDxhIGhyZWY9Ijw/cGhwIGVjaG8gaG9tZV91cmwoJy8jcGFsZXR0ZScpOyA/PiIgY2xhc3M9Ijw/cGhwIGVjaG8gJGlzX3BhbGV0dGUgPyAnY3VycmVudC1tZW51LWl0ZW0nIDogJyc7ID8+Ij7Qn9Cw0LvQuNGC0YDQsDwvYT4NCiAgICAgICAgPGEgaHJlZj0iPD9waHAgZWNobyBlc2NfdXJsKGhvbWVfdXJsKCcvI2N1cnRhaW5zJykpOyA/PiIgY2xhc3M9Ijw/cGhwIGVjaG8gKGlzX2Zyb250X3BhZ2UoKSAmJiBpc3NldCgkX0dFVFsnbG9yYV9jdXJ0YWlucyddKSAmJiAkX0dFVFsnbG9yYV9jdXJ0YWlucyddID09PSAnMScpID8gJ2N1cnJlbnQtbWVudS1pdGVtJyA6ICcnOyA/PiI+0KjRgtC+0YDRizwvYT4NCg=="], ["DQogICAgPGEgaHJlZj0iPD9waHAgZWNobyBob21lX3VybCgnLyNwYWxldHRlJyk7ID8+IiBjbGFzcz0iPD9waHAgZWNobyAkaXNfcGFsZXR0ZSA/ICdjdXJyZW50LW1lbnUtaXRlbScgOiAnJzsgPz4iPtCf0LDQu9C40YLRgNCwPC9hPg0K", "DQogICAgPGEgaHJlZj0iPD9waHAgZWNobyBob21lX3VybCgnLyNwYWxldHRlJyk7ID8+IiBjbGFzcz0iPD9waHAgZWNobyAkaXNfcGFsZXR0ZSA/ICdjdXJyZW50LW1lbnUtaXRlbScgOiAnJzsgPz4iPtCf0LDQu9C40YLRgNCwPC9hPg0KICAgIDxhIGhyZWY9Ijw/cGhwIGVjaG8gZXNjX3VybChob21lX3VybCgnLyNjdXJ0YWlucycpKTsgPz4iIGNsYXNzPSI8P3BocCBlY2hvIChpc19mcm9udF9wYWdlKCkgJiYgaXNzZXQoJF9HRVRbJ2xvcmFfY3VydGFpbnMnXSkgJiYgJF9HRVRbJ2xvcmFfY3VydGFpbnMnXSA9PT0gJzEnKSA/ICdjdXJyZW50LW1lbnUtaXRlbScgOiAnJzsgPz4iPtCo0YLQvtGA0Ys8L2E+DQo="]]}}
META
, true, 512, JSON_THROW_ON_ERROR);
echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>LoraLeya — шаг 02</title><body style="font:16px system-ui;max-width:950px;margin:40px auto;padding:16px"><h1>LoraLeya — шаг 02</h1>';
$lock = null; $pending = []; $done = []; $data = [];
try {
    $root = realpath(__DIR__);
    ll02_assert(rtrim(home_url(), '/') === 'https://loraleya.ru/test' && rtrim(site_url(), '/') === 'https://loraleya.ru/test', 'Not the expected staging URL');
    ll02_assert($root && basename($root) === 'test' && realpath(ABSPATH) === $root, 'Unexpected WordPress root');
    $dir = $root . '/wp-content/themes/loraleya';
    $prodDir = dirname($root) . '/wp-content/themes/loraleya';
    ll02_assert(is_file(dirname($root) . '/wp-load.php') && get_stylesheet() === 'loraleya' && get_template() === 'loraleya' && realpath(get_stylesheet_directory()) === $dir && realpath(get_template_directory()) === $dir && realpath($dir) === $dir, 'Unexpected theme directory');
    ll02_assert(get_option('show_on_front') === 'page' && (int)get_option('page_on_front') === 876, 'Unexpected home page configuration');
    $action = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_admin_referer('lora_step_02');
        $action = isset($_POST['operation']) && is_string($_POST['operation']) ? $_POST['operation'] : '';
        ll02_assert(in_array($action, ['apply','rollback'], true), 'Invalid operation');
    }
    $lock = fopen(__FILE__, 'rb');
    ll02_assert($lock && flock($lock, LOCK_EX | LOCK_NB), 'Another installer operation is in progress');
    foreach ($specs as $name => $spec) {
        $path = $dir . '/' . $name; $prod = $prodDir . '/' . $name;
        $stat = ll02_pair($path, $prod);
        $bytes = file_get_contents($path); $prodHash = ll02_hash($prod);
        ll02_assert(is_string($bytes) && is_string($prodHash), 'Cannot read source files');
        $hash = hash('sha256', $bytes);
        $state = $hash === $spec['before'] ? 'before' : ($hash === $spec['after'] ? 'after' : 'unknown');
        ll02_assert($state !== 'unknown', $name . ': source differs from known step 01/02 versions; no replacement');
        $data[$name] = compact('path','prod','stat','bytes','prodHash','hash','state');
    }
    if ($action !== '') {
        $target = $action === 'apply' ? 'after' : 'before';
        // Prepare every replacement and its rollback before changing any live template.
        foreach ($data as $name => $d) {
            if ($d['state'] === $target) continue;
            $next = ll02_patch($d['bytes'], $specs[$name], $target);
            $pending[$name] = ['new'=>ll02_stage($dir, $next, $d['stat']['mode'])];
            $pending[$name]['undo'] = ll02_stage($dir, $d['bytes'], $d['stat']['mode']);
        }
        foreach ($data as $name => $d) {
            ll02_pair($d['path'], $d['prod']);
            ll02_assert(ll02_hash($d['path']) === $d['hash'] && ll02_hash($d['prod']) === $d['prodHash'], 'Concurrent source change; refusing replacement');
        }
        foreach ($pending as $name => $tmp) {
            $d = $data[$name];
            ll02_pair($d['path'], $d['prod']);
            ll02_assert(ll02_hash($d['path']) === $d['hash'] && ll02_hash($d['prod']) === $d['prodHash'], 'Concurrent source change; refusing replacement');
            ll02_assert(rename($tmp['new'], $d['path']), 'Atomic replacement failed: ' . $name);
            $done[] = $name;
            if (function_exists('opcache_invalidate')) @opcache_invalidate($d['path'], true);
            ll02_assert(ll02_hash($d['path']) === $specs[$name][$target], 'Readback failed: ' . $name);
        }
        foreach ($data as $name => $d) {
            ll02_assert(ll02_hash($d['path']) === $specs[$name][$target] && ll02_hash($d['prod']) === $d['prodHash'], 'Final readback failed: ' . $name);
        }
    }
    $states = [];
    foreach ($data as $name => $d) $states[$name] = ll02_hash($d['path']) === $specs[$name]['after'] ? 'after' : 'before';
    $applied = count(array_filter($states, static function ($s) { return $s === 'after'; }));
    $result = $applied === 2 ? 'APPLIED' : ($applied === 0 ? ($action === 'rollback' ? 'ROLLED_BACK_TO_STEP_01' : 'READY') : 'MIXED_KNOWN_STATE');
    echo '<pre>' . esc_html("RESULT=$result\nSITE=" . home_url('/') . "\nTEST_PRODUCTION_FILE_SEPARATION=PASS\nDATABASE_WRITES_BY_INSTALLER=NONE\n");
    foreach ($data as $name => $d) echo esc_html($name . ' = ' . $states[$name] . "\nSHA256=" . ll02_hash($d['path']) . "\nPRODUCTION_CANDIDATE_HASH_UNCHANGED=" . (ll02_hash($d['prod']) === $d['prodHash'] ? 'PASS' : 'FAIL')) . "\n";
    echo '</pre><form method="post">'; wp_nonce_field('lora_step_02');
    if ($applied !== 2) echo '<button name="operation" value="apply">Установить меню, карточки и страницу штор</button> ';
    if ($applied !== 0) echo '<button name="operation" value="rollback">Отменить шаг 02 (сохранить шаг 01)</button>';
    echo '</form><p><a target="_blank" rel="noopener" href="' . esc_url(home_url('/#curtains')) . '">Блок штор на главной</a> · <a target="_blank" rel="noopener" href="' . esc_url(add_query_arg('lora_curtains','1',home_url('/'))) . '">Демонстрационная страница штор</a></p>';
} catch (Throwable $e) {
    echo '<pre>STOP: ' . esc_html($e->getMessage()) . "\n";
    foreach (array_reverse($done) as $name) {
        $d = $data[$name]; $target = $action === 'apply' ? 'after' : 'before';
        try {
            ll02_pair($d['path'], $d['prod']);
            ll02_assert(ll02_hash($d['path']) === $specs[$name][$target], 'Unexpected concurrent change; refusing rollback');
            ll02_assert(rename($pending[$name]['undo'], $d['path']), 'Rollback rename failed');
            if (function_exists('opcache_invalidate')) @opcache_invalidate($d['path'], true);
            ll02_assert(ll02_hash($d['path']) === $d['hash'], 'Rollback readback failed');
            echo esc_html($name . ': RECOVERED') . "\n";
        } catch (Throwable $re) { echo esc_html($name . ': RECOVERY_FAILED — ' . $re->getMessage()) . "\n"; }
    }
    echo '</pre>';
} finally {
    foreach ($pending as $tmp) foreach ($tmp as $p) if (is_file($p)) @unlink($p);
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
echo '</body></html>';
