# Исполнитель — фактический запуск native fixture 5Post 1.0.12

TASK_ID=LORA-DELIVERY-01 / SB-D04
FIXTURE_COMMIT=50d76a89f5213cc777933e9498cf8b96a98a18fb
FIXTURE_BLOB=b32edeae2ab9853a450c92868d8ba33c74846e12
ARCHIVE_SHA256=f46a20122454a684818512700efb9f96ce9dae96c3ebc0eb69385f81fc782afd
PHP=8.4.24 CLI
PHP_RUNTIME_TEST=PASS_6_OF_6
EXTERNAL_HTTP=0 (mock transport)
ACTUAL_ORDERS=0
PRODUCTION=UNCHANGED

Owner прикрепил оригинальный архив. SHA256 и Git blob fixture проверены непосредственно по байтам. Выполнен php -l, PASS. Fixture исполнил штатные классы из оригинального архива, проверил 198 PHP-файлов и хеш дерева. Запуск в локальном изолированном контейнере, не GitHub Actions. URL fopen/include и сетевые/процессные функции PHP отключены, wp_remote_request заменён строго контролируемой заглушкой, WP/БД не загружались. Дополнительный unshare -n недоступен (Operation not permitted); отдельный network namespace не заявляется. Exit 0, stderr 0 байт. SHA256 stdout: 7eca5b52dd2ac73f89c012a9c7a76d449132ad1f33884d6d3360eb6fb1fbfdca.

| Сценарий | Результат | Фактическое наблюдение |
|---|---|---|
| prepayment-discount | PASS | prepaymentSum=2650.5, paymentValue=0 |
| cash | PASS | prepaymentSum=0, paymentValue=2750.5 |
| cashless | PASS | prepaymentSum=0, paymentValue=2750.5 |
| display-order-number-differs-from-id | PASS | senderOrderId=12340000009021 при WC ID=4201 |
| overweight-rejected | PASS | отказ до mock транспорта |
| missing-point-rejected | PASS | отказ до mock транспорта |

Успешные сценарии: actual JSON совпал с независимым expected JSON, проверены два штатных эндпоинта, mock created=true и метаданные remote/sender/serialized cargo. Это не фактическая передача в 5Post.

## Существенные выводы для SB-D04-SEND-01
1. Обнаружен финансовый риск: при сохранённой сумме WooCommerce 2650.50 и скидке 100.00 штатный CASH/CASHLESS выставляет paymentValue 2750.50 (каталожная стоимость товаров 2500.50 + доставка 250). PASS означает воспроизведение штатного контракта, не коммерческую корректность. Не допускать фактической отправки с несогласованной суммой; не исправлять цену автоматически. Требуется независимая проверка сохранённых сумм/оплаты, в особенности скидок и изменившихся цен товара. Не расширять объём на произвольное внедрение COD.
2. Устойчивый senderOrderId формируется из partner_number + ведущих нулей + get_order_number(), а не внутреннего ID. Нынешнюю проверку суффикса WC ID в single-scan-shipment-contract.php заменить проверкой независимо рассчитанного идентификатора. Состояние отправки связывать с WC ID и отдельно с устойчивым senderOrderId.
3. Native fixture подтверждает сериализацию, поля товара (value, vat, vendorCode), units, коды PREPAYMENT/CASH/CASHLESS и структуру сохранённых cargoes (serialize массива id/snd/bc). Для SEND-01 ещё нужны реальная независимая сборка expected, проверка ограничений и HTTP gate; SEND-02 — durable reservation и UNKNOWN. Внешние уведомления также открыты.

SB-D04=OPEN_UNTIL_QA
STAGING_SEND_HOLD=UNCHANGED
PRODUCTION=HOLD
