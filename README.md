# Тех.Среда — лабораторная работа № 3

Для полной версии нужны Apache с mod_rewrite и разрешёнными правилами .htaccess, PHP 8 с PDO MySQL и MySQL или MariaDB. README.txt описывает раннюю статическую версию.

**В исходном проекте нет SQL-схемы и миграций.** Для функций с БД отдельно потребуется совместимая схема с таблицами users, user_sessions, user_actions, categories, products, cart_items, bookings, booking_items, event_registrations и feedback. Для отображения каталога нужны учебные записи.

1. Поместите копию проекта в htdocs/tech-sreda, включая api/.htaccess.
2. Запустите Apache и MySQL в XAMPP. Подготовьте отдельную учебную базу с указанной схемой.
3. Скопируйте db.example.php в db.php. Укажите host, port и dbname в строке подключения, затем имя пользователя и пароль в двух следующих аргументах PDO. Файл db.php оставьте локально.
4. Откройте http://localhost/tech-sreda/ при стандартном порте Apache. Статические страницы можно просмотреть и без базы.
