# Deploy to Railway

The project is already prepared: `Dockerfile` (PHP 8.3 + Apache), `docker-entrypoint.sh` (puts uploads/logs on a volume), and `config/config.php` reads Railway's MySQL variables.

## 1. Put the code on GitHub
1. Create a **private** repository (it contains your hotel's code).
2. Upload the contents of this folder so `Dockerfile` is at the repo root.
   `.gitignore` already keeps real ID photos, logs and `storage/installed.lock` out.

## 2. Create the Railway project
1. railway.com > **New Project** > **Deploy from GitHub repo** > pick the repo.
2. Railway sees the `Dockerfile` and builds with it. The first deploy may fail to reach the database. That is fine; the next steps fix it.

## 3. Add MySQL
1. In the project canvas: **+ New** > **Database** > **Add MySQL**. Keep the service name `MySQL`.

## 4. Connect the app to the database
Open the app service > **Variables** > add (use *New Variable*, paste the value):

| Variable | Value |
|---|---|
| `MYSQLHOST` | `${{MySQL.MYSQLHOST}}` |
| `MYSQLPORT` | `${{MySQL.MYSQLPORT}}` |
| `MYSQLUSER` | `${{MySQL.MYSQLUSER}}` |
| `MYSQLPASSWORD` | `${{MySQL.MYSQLPASSWORD}}` |
| `MYSQLDATABASE` | `${{MySQL.MYSQLDATABASE}}` |

(If you renamed the database service, replace `MySQL` with its name.) Optional: `APP_DEBUG=1` to see error details while testing; remove it afterwards.

## 5. Add a Volume (so ID photos and the install lock are kept)
1. App service > **Settings** > **Volumes** (or right-click the service on the canvas > **Attach Volume**).
2. Mount path: `/data`
3. Redeploy. Without this volume, uploaded guest IDs, logs and the install lock are erased on every deploy, and `install.php` would open again.

## 6. Public URL
App service > **Settings** > **Networking** > **Generate Domain**. (Add your own domain here later if you have one.)

## 7. Run the installer once
1. Open `https://YOUR-DOMAIN/install.php`.
2. Enter the administrator name, email and password, tick the box, click **Install**.
   It creates all tables, the 12 rooms and your admin account, then locks itself.
3. Sign in at `https://YOUR-DOMAIN/admin/login.php`.
4. Do this right away: until it is installed, anyone who finds the URL could run the installer.

## 8. Check it works
- Home page, rooms, availability and the sign-in pages load.
- Create a test booking and upload a test ID; redeploy; confirm the ID still opens from the admin side (proves the volume works).
- Admin > Settings: set breakfast/extra bed prices, rates, etc.

## Updating later
Push to GitHub; Railway redeploys automatically. Data stays in MySQL and in the `/data` volume.

## Troubleshooting
- **"Database connection failed"**: re-check the five variables in step 4 and that the MySQL service is running. Set `APP_DEBUG=1` to see the exact error.
- **502 / app won't start**: open the app's **Deploy Logs**. The container must listen on Railway's `$PORT` (the Dockerfile already does).
- **install.php says "Already installed"**: the lock is on the volume; that is expected after the first install. To reinstall (erases all data) delete `/data/storage/installed.lock` from the volume.
- **Email**: confirmations are written to `storage/logs/mail.log`; no SMTP is configured.
