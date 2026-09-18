# Quiz Portal

A live, Kahoot-style quiz game: PHP + MySQL backend, plain HTML/CSS/JS frontend (no framework). Teachers author quizzes and host live games; students join with a 6-digit code and answer in real time (updates via polling, no websockets).

## Local setup (XAMPP)

XAMPP is installed at `C:\xampp2`.

1. **Copy or symlink this folder into htdocs**, e.g.:
   ```powershell
   New-Item -ItemType SymbolicLink -Path "C:\xampp2\htdocs\quiz-portal" -Target "C:\quiz-portal"
   ```
   (or just copy `C:\quiz-portal` into `C:\xampp2\htdocs\quiz-portal`).
2. **Start Apache and MySQL** from the XAMPP Control Panel (`C:\xampp2\xampp-control.exe`).
3. **Create the database**: open `http://localhost/phpmyadmin`, go to the *Import* tab, and import [`db/schema.sql`](db/schema.sql) — this creates the `quiz_portal` database and all tables.
4. Browse to **`http://localhost/quiz-portal/`**.

## First use

1. Click **"I'm a teacher"** → you'll land on a one-time **setup page** to create the first admin account (username + password).
2. Log in, then **"+ New quiz"** to add questions (4 options each, pick the correct one, set a time limit).
3. From the top bar, **"Host a Game"** → pick the quiz → you get a 6-digit game code on the host screen.
4. Students go to `http://<your-ip>/quiz-portal/play/` on their own devices, enter the code + a nickname.
5. On the host screen: **Start game** → **Show results** → **Show leaderboard** → **Next question** ... repeats until the final podium.

Scoring is speed-based like Kahoot: faster correct answers earn more points (500–1000), wrong answers earn 0.

## Notes

- `config.php` uses `root`/no password and connects to `127.0.0.1:3307` — this XAMPP instance's MySQL runs on port 3307, not the default 3306 (check `C:\xampp2\mysql\bin\my.ini`). Adjust `DB_HOST`/`DB_PORT` there if your MySQL is configured differently.
- This is local-dev only for now; it isn't deployed anywhere. To host it for real, put the `quiz-portal/` folder + a MySQL database on any standard PHP/MySQL (LAMP) host and update `config.php`.
- For students on other devices (phones) to reach it, they need to hit your machine's LAN IP (e.g. `http://192.168.x.x/quiz-portal/`), not `localhost`, and Windows Firewall must allow inbound connections to Apache's port 80.
