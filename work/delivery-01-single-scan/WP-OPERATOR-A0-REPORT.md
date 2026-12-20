# WP-OPERATOR-A0 — отчёт локального оператора WordPress

Дата: 2026-12-20  
PROJECT=loraleya  
TASK_ID=LORA-DELIVERY-01 / SB-D04 / A0  
ROLE=WP_OPERATOR  
MODE=READ_ONLY_CAPABILITY_CHECK  
A0=COMPLETED_WITH_LIMITATIONS  
READY_FOR_SCOPED_TASK=HOLD  
INSTALLATION=NOT_AUTHORIZED  
PRODUCTION=HOLD

## 1. Происхождение и границы доказательств

Документ подготовлен Настройщиком Codex на основании отчёта локального Codex на Acer, переданного Owner в диалоге. Настройщик лично прочитал через GitHub три исходных задания по точным коммитам; локальные FTPS-измерения и проверка CI-архива ниже представлены как результаты оператора, а не как независимая повторная проверка Настройщиком. Owner отдельно разрешил публикацию отчёта. Публикация не является допуском A1, установкой или изменением пакета.

- [WP-OPERATOR-A0.md](https://github.com/boyarinn7/loraleya/blob/94c9116b1d29191ce84855e410e569ddf9ad3c77/work/delivery-01-single-scan/WP-OPERATOR-A0.md)
- [STAGE-A-HANDOFF.md](https://github.com/boyarinn7/loraleya/blob/94c9116b1d29191ce84855e410e569ddf9ad3c77/work/delivery-01-single-scan/STAGE-A-HANDOFF.md)
- [QA-HANDOFF.md](https://github.com/boyarinn7/loraleya/blob/dcb8a7efab31618dabafd627170d8b918af578ff/work/delivery-01-single-scan/QA-HANDOFF.md)

## 2. Организация оператора и транспорт

- Acer / Windows: локальный Codex, PowerShell, GitHub CLI 2.65.0. Чтение репозитория через gh CLI подтверждено после перезагрузки без очистки переменных окружения; авторизация сохранена в защищённом хранилище. GitHub-токен ограничен чтением репозитория на этапе A0.
- Создан и проверен локальный `C:\codex-loraleya\AGENTS.md`; ранее файла не было. Закреплены шесть правил Owner: чтение по умолчанию, любое изменение только после прямой отдельной команды Owner, только выделенная учётка TEST, запрет production, запрет раскрытия секретов и отключения TLS, задания и пакеты Git по точным коммитам. Перед каждым новым заданием требуется читать файл. Эти правила не заменяют техническое разграничение полномочий.
- В ISPmanager Owner создал выделенную FTPS-учётку TEST с домашней директорией `/www/loraleya.ru/test/wp-content/mu-plugins/` (путь панели, не подтверждённый абсолютный системный путь). Двойная HTTP-авторизация сохранена.
- Проверены TLS и чтение FTP-корня через PowerShell/curl, затем непосредственно локальным Codex через FtpWebRequest с EnableSsl=true, TLS 1.2, проверкой сертификата и защищённым локальным импортом учётных данных. Пароль не опубликован. Отдельная серверная защита только от записи не подтверждена; допускаются лишь read-only операции A0. Попытки выхода за FTP-корень и обращения к production не предпринимались.
- Предыдущий зависший локальный FTPS-запрос завершился самостоятельно с ошибкой протокола до принудительной остановки. Другие процессы не затронуты, незавершённых запросов оператора нет. Повторные проверки выполнены отдельными процессами PowerShell с ограничением 45 секунд каждый. Тайм-аут loader потребовал повторной попытки. Первоначальный запрос с некорректными бинарными данными отброшен.

## 3. Повторный SHA-256 по прочитанным байтам

| Файл | Размер | SHA-256 | Сопоставление |
|---|---:|---|---|
| lora-delivery-sync-loader.php | 1545 | `703d8f6616a376fdf15ae18564f6229b7018f59f75a3425f396dfd0f5ad42548` | Совпадает с предыдущим чтением и reference-old |
| loraleya-5post-test-guard.php | 3037 | `b15a3c04bbb216dbf6b76717d0ad6636e9aa0e5b9ed08fbe124c8ede9df288f0` | Совпадает с предыдущим чтением; отдельный эталон guard в MANIFEST отсутствует |

PHP-файлы не исполнялись. Хеши вычислены без сохранения прочитанного содержимого на диск. Совпадение guard при двух чтениях не является независимым доказательством его версии или фактической активности.

## 4. Проверка пакета локальным Codex

| Проверка | Результат |
|---|---|
| Коммит задания | `94c9116b1d29191ce84855e410e569ddf9ad3c77` |
| Runtime commit | `dcb8a7efab31618dabafd627170d8b918af578ff` |
| CI run | [50451343005](https://github.com/boyarinn7/loraleya/actions/runs/50451343005) |
| Artifact ID | `17294299200` |
| Скачивание на Acer | PASS |
| SHA256 внешнего архива | PASS: `ff3a8375c38100e98d18e47d5878f952ae860cbf6a7b6eeb90d49d8da59484c2` |
| SHA256 вложенного ZIP | PASS: `d97707f601d9e0147fdc2a1d2cd2deeb3819af3c5b963ab06692d4512822635d` |
| MANIFEST commit | PASS |
| Файлы MANIFEST | 37/37 PASS |
| Дополнительные файлы вне MANIFEST | 0 |
| Соответствие QA-HANDOFF.md | PASS |
| Статус пакета | REVIEW_ONLY_DO_NOT_INSTALL |

Документы и пакет сохранены на Acer в `C:\codex-loraleya\A0-17294299200\`; `artifact.zip` доступен локально. Содержимое PHP из архива не исполнялось. Reference-old не является фактическим backup.

## 5. Инвентаризация тестовых MU-плагинов

В ранее прочитанном корне FTPS TEST 13 записей (без "." и ".."); при повторной проверке подтверждены два файла с хешами:

- lora-delivery-sync-loader.php — SHA256 подтверждён
- loraleya-5post-test-guard.php — SHA256 подтверждён
- lora-delivery-sync/
- lora-ready-commerce-01.php
- 5post-order-dump.php
- lora-delivery-checkout-fix-r3.php
- loraleya-5post-test-ajax.php
- lora-sb-d04-runtime-probe.php
- wp-staging-optimizer.php
- lora-delivery-order-guard.php
- lora-checkout-interface-r1.php
- lora-delivery-locality-adapter.php
- ll-staging-lock.php

В полученном списке отсутствовали lora-delivery-sync-rollback-hold.php и lora-delivery-single-scan-loader.php. Фактическая активность компонентов во время работы WordPress не проверялась.

## 6. Матрица A0

| Параметр | Статус | Основание |
|---|---|---|
| GIT_PACKAGE_VERIFIED | YES | Коммит и 37/37 контрольных сумм подтверждены оператором |
| TEST_SCOPE_VERIFIED | UNKNOWN | Путь в панели и ожидаемый состав корня известны; нет независимого подтверждения абсолютного пути и изоляции FTP-корня |
| FILE_MANAGER_AVAILABLE | YES_FTPS_READ | Подтверждено штатное чтение файлов через FTPS |
| BACKUP_CAPABILITY | UNKNOWN | Не подтверждено допустимое место фактического backup вне webroot и MU root |
| RESTORE_CAPABILITY | UNKNOWN | Не подтверждён безопасный механизм восстановления |
| WP_CLI_AVAILABLE | UNKNOWN | Нет подтверждённого изолированного CLI тестового сайта |
| PHP_8_2_OR_HIGHER | UNKNOWN | Версия серверного PHP не установлена |
| MYSQLI_AVAILABLE | UNKNOWN | Состав серверных PHP-расширений не подтверждён |
| TEST_WORKER_DRAIN_CAPABILITY | UNKNOWN | Не установлена возможность прекращения только test workers |
| SCHEDULER_CAPABILITY | UNKNOWN | Не подтверждён независимый планировщик вне общего WP-Cron |
| READY_FOR_SCOPED_TASK | HOLD | Не закрыты условия изоляции, безопасного восстановления и иных гейтов A1 |

## 7. Итог и передача Исполнителю / ГА / СБ

```text
AGENTS_MD=CREATED_VERIFIED
PREVIOUS_FTPS_REQUEST=TERMINATED
FTPS_TEST_READ=PASS
TLS_VALIDATION=ENABLED
LOADER_SHA256=PASS
TEST_GUARD_SHA256=PASS_REPEAT_ONLY
GIT_PACKAGE_VERIFIED=YES
MANIFEST_COMMIT=PASS
MANIFEST_FILES=37/37_PASS
TEST_SCOPE_VERIFIED=UNKNOWN
FILE_MANAGER_AVAILABLE=YES_FTPS_READ
BACKUP_CAPABILITY=UNKNOWN
RESTORE_CAPABILITY=UNKNOWN
WP_CLI_AVAILABLE=UNKNOWN
PHP_8_2_OR_HIGHER=UNKNOWN
MYSQLI_AVAILABLE=UNKNOWN
TEST_WORKER_DRAIN_CAPABILITY=UNKNOWN
SCHEDULER_CAPABILITY=UNKNOWN
READY_FOR_SCOPED_TASK=HOLD
INSTALLATION=NOT_AUTHORIZED
PRODUCTION=HOLD
SERVER_WRITES_BY_OPERATOR_DURING_A0=0
GITHUB_WRITES_BY_OPERATOR_DURING_A0=0
DATABASE_OPERATIONS=0
SECRETS_DISCLOSED=0
A0=COMPLETED_WITH_LIMITATIONS
```

Настройка локального Codex и файлового транспорта успешна. Требуется адресное решение Исполнителя, ГА и СБ о минимальном способе закрытия оставшихся гейтов A1 (и соответствующее независимое QA-заключение). Настройщик рекомендует не расширять доступ оператора до общей учётки хостинга без конкретной обоснованной необходимости. При невозможности изолированной остановки test workers — HOLD по STAGE-A-HANDOFF.md. Не заменять фактический backup эталонными исходниками, не запускать общий WP-Cron, не менять production или HTTP-auth. Отдельный допуск Owner и предусмотренные решения QA/SB/GA остаются обязательными для установки и реального цикла.

В рамках A0 код и настройки WordPress не изменялись, файлы не загружались и не удалялись, обращения к базе/API 5Post и реальные внешние эффекты не выполнялись. Создание выделенной учётки TEST и локальных настроек выполнено как согласованная Owner настройка транспорта. Настоящая запись отчёта в отдельной ветке выполнена по отдельной прямой команде Owner после завершения A0.
