# Тестирование REST API — лабораторная работа №7

## Результаты

| № | Запрос | Ожидаемый код | Полученный код | Результат и скриншот |
| --- | --- | --- | --- | --- |
| 1 | `GET /api/orders` | 200 | 200 | Массив из 4 заказов. [Скриншот](../../../images/lab7_01_orders_200.png) |
| 2 | `POST /api/dishes` | 201 | 201 | Создано блюдо id=7; Location: /api/dishes/7. [Скриншот](../../../images/lab7_02_create_dish_201.png) |
| 3 | `PATCH /api/dishes/7` | 200 | 200 | Цена блюда id=7 изменена с 250 на 300; остальные поля сохранены. [Скриншот](../../../images/lab7_03_patch_dish_200.png) |
| 4 | `DELETE /api/dishes/7` | 204 | 204 | Тестовое блюдо удалено; тело ответа пустое. [Скриншот](../../../images/lab7_04_delete_dish_204.png) |
| 5 | `POST /api/orders` | 400 | 400 | Тело abc отвергнуто; ответ содержит error. [Скриншот](../../../images/lab7_05_invalid_json_400.png) |
| 6 | `POST /api/orders` | 422 | 422 | Короткое имя клиента; ответ содержит error и errors.clientName. [Скриншот](../../../images/lab7_06_validation_422.png) |
| 7 | `GET /api/orders/999999` | 404 | 404 | Заказ id=999999 отсутствует. [Скриншот](../../../images/lab7_07_not_found_404.png) |
| 8 | `DELETE /api/dishes/1` | 409 | 409 | Блюдо id=1 связано с заказом id=5; удаление запрещено. [Скриншот](../../../images/lab7_08_conflict_409.png) |
| 9 | `DELETE /api/orders` | 405 | 405 | DELETE для коллекции запрещён; Allow: GET, POST. [Скриншот](../../../images/lab7_09_method_405.png) |
| 10 | `POST /api/orders` | 201 | 201 | Создан заказ id=6; Location: /api/orders/6; статус new. [Скриншот](../../../images/lab7_10_create_order_201.png) |
| 11 | `PATCH /api/orders/6` | 200 | 200 | Статус тестового заказа id=6 изменён на ready. [Скриншот](../../../images/lab7_11_patch_order_200.png) |
| 12 | `DELETE /api/orders/6` | 204 | 204 | Тестовый заказ удалён; тело ответа пустое. [Скриншот](../../../images/lab7_12_delete_order_204.png) |
| 13 | `GET /api/stats` | 200 | 200 | 4 заказа, 6 блюд; cooking=2, ready=1, paid=1, new=0. [Скриншот](../../../images/lab7_13_stats_200.png) |
| 14 | `GET /api/orders?status=cooking` | 200 | 200 | Возвращены 2 заказа со статусом cooking. [Скриншот](../../../images/lab7_14_filter_200.png) |

## Тела запросов

Для запросов с телом отправлялся заголовок `Content-Type: application/json`.

| № проверки | Тело |
| --- | --- |
| 2 | `{"name":"Тестовое блюдо","description":"Для проверки API","price":250}` |
| 3 | `{"price":300}` |
| 5 | `abc` |
| 6 | `{"clientName":"А","dishId":1,"total":400}` |
| 10 | `{"clientName":"Тестовый клиент","dishId":1,"total":400}` |
| 11 | `{"status":"ready"}` |

## Дополнительные проверки ответов

- Для обоих ответов 201 проверено соответствие Location идентификатору созданного ресурса.
- PATCH блюда изменил price на 300; PATCH заказа изменил status на ready.
- Для обоих ответов 204 подтверждено отсутствие тела.
- В ответе 422 присутствуют общее поле error и объект errors с ошибкой clientName.
- Для 405 проверен заголовок Allow: GET, POST.
- После удаления тестовых записей статистика снова показывает 4 заказа и 6 блюд.
- Фильтр status=cooking возвращает ровно 2 заказа; оба имеют указанный статус.

## Коды ошибок

| Код | Проверенная ситуация |
| --- | --- |
| 400 | Некорректный JSON в теле запроса |
| 404 | Заказ с указанным id отсутствует |
| 405 | Метод не поддерживается для существующего URL |
| 409 | Попытка удалить блюдо со связанными заказами |
| 422 | Ошибка валидации имени клиента |

## Исходные ответы

- Проверка 1: [HTTP-ответ](lab7_responses/01_orders_200.http), [результат проверки](lab7_responses/01_orders_200.json).
- Проверка 2: [HTTP-ответ](lab7_responses/02_create_dish_201.http), [результат проверки](lab7_responses/02_create_dish_201.json).
- Проверка 3: [HTTP-ответ](lab7_responses/03_patch_dish_200.http), [результат проверки](lab7_responses/03_patch_dish_200.json).
- Проверка 4: [HTTP-ответ](lab7_responses/04_delete_dish_204.http), [результат проверки](lab7_responses/04_delete_dish_204.json).
- Проверка 5: [HTTP-ответ](lab7_responses/05_invalid_json_400.http), [результат проверки](lab7_responses/05_invalid_json_400.json).
- Проверка 6: [HTTP-ответ](lab7_responses/06_validation_422.http), [результат проверки](lab7_responses/06_validation_422.json).
- Проверка 7: [HTTP-ответ](lab7_responses/07_not_found_404.http), [результат проверки](lab7_responses/07_not_found_404.json).
- Проверка 8: [HTTP-ответ](lab7_responses/08_conflict_409.http), [результат проверки](lab7_responses/08_conflict_409.json).
- Проверка 9: [HTTP-ответ](lab7_responses/09_method_405.http), [результат проверки](lab7_responses/09_method_405.json).
- Проверка 10: [HTTP-ответ](lab7_responses/10_create_order_201.http), [результат проверки](lab7_responses/10_create_order_201.json).
- Проверка 11: [HTTP-ответ](lab7_responses/11_patch_order_200.http), [результат проверки](lab7_responses/11_patch_order_200.json).
- Проверка 12: [HTTP-ответ](lab7_responses/12_delete_order_204.http), [результат проверки](lab7_responses/12_delete_order_204.json).
- Проверка 13: [HTTP-ответ](lab7_responses/13_stats_200.http), [результат проверки](lab7_responses/13_stats_200.json).
- Проверка 14: [HTTP-ответ](lab7_responses/14_filter_200.http), [результат проверки](lab7_responses/14_filter_200.json).

## Вывод

Все 14 выполненных проверок завершились успешно. Подтверждены создание, получение списка, частичное изменение и удаление ресурсов, работа фильтра и статистики, возврат Location при создании и корректные ответы в проверенных ошибочных ситуациях. Результаты подтверждены скриншотами curl и сохранёнными HTTP-ответами. Проверки относятся к перечисленным сценариям и не являются полным аудитом всех возможных входных данных.
