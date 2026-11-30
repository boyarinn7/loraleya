# Лора Лея — короткие шаблоны для рабочих задач и передачи контекста

Тексты адаптировать к конкретной работе. Все `<...>` заполнить реальными сведениями, не подставлять догадки. Один полноценный документ лучше серии из десяти подтверждений.

## A. ГА → Исполнителю (поручение на один законченный результат)

**TASK_ID:** <unique>
**Зачем:** <измеримый пользовательский результат и срок>
**Рабочая кодовая база:** `boyarinn7/loraleya`, `<branch>` + точный `<base_commit_sha>`.
**Где менять:** <конкретные пути или ограниченный каталог>.
**Что не менять:** <production, чужие разделы, secrets, платежи/реклама без допуска>.
**Материалы:** <дизайн/URL/проверяемые refs и нужные факты>.
**Критерии:** <изменённое поведение, тестовые сценарии desktop/mobile, негативные случаи>.
**Права:** <разрешённые code commits/PR, staging; отдельные production gates>.
**Встроенная проверка:** до изменения убедиться, что точная кодовая база и нужные файлы доступны в реальной рабочей среде; при PASS продолжить без отдельного доклада.
**Если STOP:** сохранить точную ошибку, не удалять/переделывать другие части, сообщить только блокер.
**Одна сдача:** commit/branch, summary diff, тесты (что выполнено/нет), результаты и сомнения, что осталось, решение о готовности для GA.

Правило: Git commit подтверждает код, не реальный live deploy. Не подменять отсутствие owner test отчётом «PASS».

## B. Исполнитель → ГА (сдача)

**TASK_ID:** <тот же>
**BASE → RESULT:** <commit/base → commit/result>, изменённые пути и blob при необходимости.
**Что работает:** <точные подтверждённые сценарии>.
**Что проверено:** <среда, команды, evidence, результат>.
**Не проверено:** <конкретные риски/ограничения>.
**Предыдущие отрицательные выводы:** <сохранить>.
**Production deployment:** NOT_DONE / OWNER_VERIFIED + ссылка на свидетельство.
**Нужен ли независимый review:** <по риску, не автоматически>.
**Следующий шаг:** <одно действие без автоматического изменения live>.

## C. S0+S1: исходящий Head/ГА → полный HANDOFF

**HANDOFF_ID / Дата / роль:** <...>
**CONTROL_BRANCH_COMMIT:** `organization-of-work@<sha>`.
**CODE_BASES:** `main@<sha>`, `dev@<sha>`, отдельные открытые задачи со своими refs.
**Активный ответственный до и после:** <имя роли/диалог; не публиковать личные контакты>.
**Цель и срок:** <планируемый результат, в т.ч. 2026-12-06 и до 2027-01-01, если актуальны>.
**Подтверждённое завершено:** <кратко, с evidence exact refs>.
**Не завершено/отложено:** <не терять бэклог>.
**Открытые риски/FAIL:** <без переименования в PASS>.
**Факты, требующие свежей проверки:** <продукция сайта, состояние платёжного/рекламного кабинета>.
**Не менять без Owner:** <production, платежи, заказы, budget, secrets>.
**Действующие разрешения:** <точно или NONE>.
**Следующее разрешённое действие:** <одно цельное задание>.
**Что новому диалогу прочитать:** <все FULL и все ADDRESSED из источникового манифеста + база/дельта>.
**SUCCESSION_ID:** <unique>.
**SOURCE_MANIFEST:** <INDEX | FULL/ADDRESSED | COMMIT | PATH | BLOB | READ_SCOPE | WHY_NORMATIVE | STATUS>.
**S2_PRE_CANDIDATE_CHD:** PENDING до независимой проверки.
**GIT_READBACK:** PASS/NOT_VERIFIED; <проверенный commit, blob, branch tip>.

Исходящий фиксирует и публикует этот handoff только при реальной смене.

## D. S3: личный CONTEXT_LOCK кандидата (только после S2 PASS)

После собственного чтения источников:

```text
PROJECT=LORA_LEYA
ROLE=HEAD|GA
SUCCESSION_ID=<unique>
CANDIDATE_ID=<Owner-selected separate chat>
STATUS=CANDIDATE_ONLY_NOT_ACTIVE
S2_CHD_PRE_CANDIDATE=<exact PASS ref>
PERSONAL_SOURCE_READS=<FULL/ADDRESSED and observed blobs>
CONTEXT_LOCK=SCOPED_ESTABLISHED|INCOMPLETE
CONTROL_COMMIT=<actual pinned SHA>
CODE_BASE=<actual branch@SHA or NOT_ESTABLISHED>
PRIORITY=<one result/date>
EVIDENCE_LIMITS=<known unknowns>
FORBIDDEN=<production/ads/secrets/etc>
NEXT_ALLOWED=<concrete task>
OWNER_ROLE_CONFIRMATION=PENDING|CONFIRMED
```

Даже после OWNER_ROLE_CONFIRMATION кандидат не является ACTIVE до S5. В LOCK обязателен собственный содержательный анализ, а не только SHA.

## D1. S2: независимый аудит исходного пакета до кандидата

Независимость от исходящего/автора/кандидата; exact HANDOFF_COMMIT; FULL/ADDRESSED сверка; сохранение HOLD/FAIL; Git readback; вердикт PRE_CANDIDATE_PASS=PASS_SCOPED|HOLD|INCONCLUSIVE с точными исправлениями. Без PASS кандидата не запускать.

## D2. S4: независимый аудит личного LOCK и Owner acceptance

LOCK_COMMIT; исходный manifest/S2; личное восстановление, соблюдение норм и негативной истории; CONTEXT_CONFORMANCE=PASS_SCOPED|HOLD|INCONCLUSIVE. Это второй самостоятельный независимый verdict. Затем Owner принимает конкретного CANDIDATE_ID и LOCK_COMMIT.

## D3. S5: финальная исключительная передача

SUCCESSION_ID; AUTHORITY=Head_for_GA|Owner_for_Head; OLD_ACTIVE; NEW_CANDIDATE; S1_HANDOFF; S2_PASS; S3_LOCK; S4_PASS; OWNER_ACCEPTANCE; DELTA_AFTER_FREEZE; CUTOVER_COMMIT/TREE/PARENT/PATH/BLOB; BRANCH_REMOTE_READBACK. При полном PASS старый RETIRED и новый единственный ACTIVE_EXCLUSIVE. При сбое старый ACTIVE, новый CANDIDATE_ONLY.

## E. Решение ГА о приёмке

**TASK_ID / RESULT_COMMIT:** <...>.
**VERDICT:** ACCEPT_SCOPED / HOLD_BLOCKER / NEEDS_FIX / INCONCLUSIVE.
**Проверены критерии:** <что реально проверялось и кем>.
**Не установлено:** <реальный production, платежи, доставка, SEO или метрики>.
**Исправления:** <единое адресное поручение по важному дефекту; без полного повторного аудита>.
**Дальше:** <передать Head только завершённый этап или стратегический блокер>.

## F. Производственный выпуск / рекламные расходы (отдельный Owner gate)

**Точный объект:** <commit/theme/marketing campaign>.
**Предпродуктивная проверка:** <backup, rollback, staging test, контрольный сценарий>.
**Кто и что делает на live:** <approved roles; не включать credentials>.
**Допуск Owner:** <явная формулировка>.
**Ожидаемый результат и контроль:** <конкретные страницы/метрики>.
**План отката/остановки:** <коротко и исполнимо>.
**Результат:** <фактически опубликовано / не опубликовано, раздельно от кода в Git>.

Не считать существование этого шаблона разрешением на publication, платежи или списания.
