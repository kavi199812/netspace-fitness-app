# Putting the app on Hostinger shared hosting

The JavaScript is built on your own computer and committed in `public/build`, so the server needs only PHP, Composer and Git (all there on Hostinger).

## One-time setup

**1. In hPanel (Hostinger)**
- Advanced > PHP Configuration: PHP **8.3 or 8.4**. Make sure these extensions are on: bcmath, ctype, curl, dom, fileinfo, mbstring, openssl, pdo_mysql, tokenizer, xml, zip.
- Databases > MySQL: create a database, a user and a password. Write down the three names.
- Advanced > SSH Access: enable it. Write down the IP, the port (usually 65002) and the username.
- Make sure SSL (https) is active for the domain.
- Optional: Emails > create a mailbox, so the app can email you and your customers.

**2. On your computer:** push the code to a **private** GitHub repository.

**3. On the server (SSH)**, replace `DOMAIN` with the folder name under `~/domains/`:

```bash
cd ~/domains/DOMAIN
git clone git@github.com:YOUR-USER/YOUR-REPO.git fitness     # needs a read-only deploy key, see below
cd fitness
cp .env.production.example .env
nano .env                       # fill in every CHANGE ME
php artisan key:generate
bash deploy.sh                  # composer install, migrate, caches
chmod -R 775 storage bootstrap/cache
```

**Deploy key (so the server may read the private repo):**
```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_deploy -N ""
cat ~/.ssh/github_deploy.pub    # add this on GitHub: repo > Settings > Deploy keys (read-only)
printf 'Host github.com\n  IdentityFile ~/.ssh/github_deploy\n  IdentitiesOnly yes\n' >> ~/.ssh/config
```

**4. Make the website show the `public` folder**
```bash
cd ~/domains/DOMAIN
mv public_html public_html_old
ln -s ~/domains/DOMAIN/fitness/public public_html
```
If the site then shows a 403 or 404, undo with `rm public_html && mv public_html_old public_html` and ask for the alternative.

**5. Create your admin login**
```bash
cd ~/domains/DOMAIN/fitness
php artisan app:make-admin you@example.com --name="Your Name"     # asks for a password
```

**6. In the app:** sign in, then Admin > Settings: paste the Claude API key and press "Test key".

## Every update afterwards

On your computer:
```powershell
npm run build
git add -A
git commit -m "What changed"
git push
```
On the server:
```bash
cd ~/domains/DOMAIN/fitness && git pull && bash deploy.sh
```

## Safety checklist
- `.env` is never committed (it is in `.gitignore`).
- `APP_DEBUG=false` and `SCAN_DRIVER=claude` on the live server.
- Back up the database now and then: hPanel > Databases > phpMyAdmin > Export.
