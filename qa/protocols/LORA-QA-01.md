# LORA-QA-01 — фактический протокол

Источник: вывод консоли Owner в текущем диалоге, 11–12 декабря 2026. Сводка без имен учетных записей и идентификатора Gravatar. Не сырой машинный лог.

## Функциональный запуск lora_qa01_wp.py

| Проверка | Результат |
|---|---|
| desktop home | PASS |
| desktop order form | PASS |
| desktop velvet modal-to-form | PASS |
| desktop tulle modal-to-form | PASS |
| mobile tulle modal-to-form | PASS |
| desktop JavaScript | FAIL (Failed to fetch) |
| mobile JavaScript | FAIL (Failed to fetch) |

QA01_SUMMARY 5 / 7. HTTP_ERRORS []. Диагностика lora_qa01_jsdiag.py: во всех шести загрузках источник ошибки fetchCount в assets/js/main.js:475, заблокирован action loraleya_get_cart. Проверен обработчик в Git: archive/custom-order/2026-12-11/theme/functions.php, commit bfd580ded03ad3e5a4168022c9b8c8e5ee3e6f1c. После разрешения только этого действия выполнен отдельный повтор JS-проверок.

## Последний запуск lora_qa.py (историческая версия в legacy)

```text
AUTH_VAULT_LOADED
desktop QA_ACCESS_PASS
AUTH_VAULT_SAVED
desktop /test/ PASS
CART_AJAX [[200, true], [200, true]] JS_ERRORS [] HTTP_ERRORS []
desktop /test/curtains/ PASS
CART_AJAX [[200, true]] JS_ERRORS [] HTTP_ERRORS []
desktop /test/individualnyy-zakaz/ PASS
CART_AJAX [[200, true]] JS_ERRORS [] HTTP_ERRORS []
mobile QA_ACCESS_PASS
mobile /test/ PASS
CART_AJAX [[200, true], [200, true]] JS_ERRORS [] HTTP_ERRORS []
mobile /test/curtains/ PASS
CART_AJAX [[200, true]] JS_ERRORS [] HTTP_ERRORS []
mobile /test/individualnyy-zakaz/ PASS
CART_AJAX [[200, true]] JS_ERRORS [] HTTP_ERRORS []
QA_JS_SUMMARY 6 / 6
```

Из вывода исключены строки BLOCKED_REQUESTS: во всех загрузках заблокированы api-maps.yandex.ru и secure.gravatar.com; на главной также изображения «Праздничный-стол» (1024x768 desktop, 400x300 mobile). Их работа не оценивалась. Первый запуск этой версии также 6/6 PASS, AUTH_VAULT_SAVED. Повторный запуск подтвердил использование сохраненной авторизации без ввода паролей.

Итог: 5/5 функциональных и 6/6 JS-проверок в отдельных исторических запусках. ГА принял заявленный объем. Новая объединенная версия еще не запускалась на сайте. 47 ранее пройденных испытаний индивидуального заказа не повторялись; 48–50 не закрывались. Production не проверялся.
