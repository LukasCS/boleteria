"""Checks everything a visitor is told, against the real thing.

    python scripts/see_it_run.py           checks and the app in Chrome
    python scripts/see_it_run.py --bench   the same, plus scripts/bench.php as in the README (one and four at a time)

1. In Docker (scripts/Dockerfile.check: PHP 8.3, Composer, Node; limited to 4 CPUs) on a copy of the project:
   scripts/check.sh (the tests, both race checks, the door page script, QR codes decoded with jsQR, scans over
   HTTP) and composer audit.
2. With --bench: the app with its caches built, PHP's server with 4 workers and OPcache, and scripts/bench.php
   with 300 requests one at a time and 500 four at a time, in the same container.
3. The app in Chrome, in production mode in Docker, with the demo data: the event list, buying 2 tickets through
   the form, the ticket page with its 2 QR codes, the door account signing in, and the door page. The camera is
   Chrome's fake camera playing a picture of the first ticket's QR code (made with ffmpeg), so the page's own
   camera and QR reader let the person in; showing it again says Already used. Then the code box.

The app needs its server, so there is no published page to check. Needs Docker, Playwright, Chrome and ffmpeg.
Exit code 1 when a check fails.
"""
import os
import pathlib
import re
import shutil
import subprocess
import sys
import tempfile
import time
import urllib.request

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.stdout.reconfigure(encoding="utf-8", errors="replace")
IMAGE = "boleteria-check"
LIVE = "boleteria-see-it-run"
CACHE = "boleteria-composer:/composer"
PORT = 13061
COPY = ("mkdir /w && cd /src && tar --exclude=./vendor --exclude=./.env --exclude='./database/*.sqlite'"
        " --exclude=./storage/logs --exclude=./storage/framework -cf - . | tar -xf - -C /w && cd /w"
        " && mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views")
PASSWORD = "boleteria-demo"  # the demo password written in README.md
SLUG = "festival-rock-del-desierto"  # the event scripts/check.sh buys for
results = []
RECORD = os.environ.get("RECORD_SHOTS")   # set by tools/record_run.py: the whole check output and more pictures


def check(name, good, detail=""):
    results.append(bool(good))
    print(("ok   " if good else "FAIL ") + name, detail, flush=True)


def build_image():
    built = subprocess.run(["docker", "build", "-q", "-t", IMAGE, "-f", str(ROOT / "scripts" / "Dockerfile.check"), str(ROOT / "scripts")],
                           capture_output=True, timeout=1800)
    check("the check image builds (PHP 8.3, Composer, Node 24)", built.returncode == 0, built.stderr.decode(errors="replace")[-500:])
    return built.returncode == 0


# Production setup shared by the bench and the live app: packages, key, database with demo data, caches.
PRODUCTION = ("cp .env.example .env && sed -i -e 's/^APP_ENV=.*/APP_ENV=production/' -e 's/^APP_DEBUG=.*/APP_DEBUG=false/'"
              " -e 's/^LOG_LEVEL=.*/LOG_LEVEL=warning/' .env && echo ORDERS_PER_MINUTE=${ORDERS:-20} >> .env"
              " && php artisan key:generate --force -q && touch database/database.sqlite && php artisan migrate --force -q"
              " && php artisan db:seed --force -q && php artisan config:cache -q && php artisan route:cache -q && php artisan view:cache -q")
# Laravel's server.php serves the current folder, so it starts inside public/ (as scripts/check.sh does).
SERVER = "cd public && exec env PHP_CLI_SERVER_WORKERS=4 php -d opcache.enable_cli=1 -S {addr} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"


def docker_checks(bench):
    script = (COPY + " && php --version | head -1 && scripts/check.sh > /tmp/check.txt 2>&1; echo \"check exit $?\"; cat /tmp/check.txt;"
              " composer audit --no-interaction 2>&1 | tail -5")
    if bench:
        script += ("; rm -f .env database/database.sqlite bootstrap/cache/*.php"
                   " && ORDERS=100000 && " + PRODUCTION + " && (" + SERVER.format(addr="127.0.0.1:8100") + " >/tmp/bench-server.log 2>&1 &);"
                   " for i in $(seq 1 60); do curl -fs http://127.0.0.1:8100/up >/dev/null && break; sleep 0.5; done;"
                   " echo \"login page: $(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8100/login)\";"
                   " echo '== bench 300 1'; php scripts/bench.php http://127.0.0.1:8100 300 1; echo '== bench 500 4'; php scripts/bench.php http://127.0.0.1:8100 500 4")
    ran = subprocess.run(["docker", "run", "--rm", "--cpus=4", "-v", f"{ROOT}:/src:ro", "-v", CACHE, IMAGE, "bash", "-c", script],
                         capture_output=True, timeout=3000)
    said = re.sub(r"\x1b\[[0-9;]*m", "", ran.stdout.decode("utf-8", "replace"))
    if RECORD:
        print(said, flush=True)
    if not said.strip():
        print(f"     docker exit {ran.returncode}: {ran.stderr.decode('utf-8', 'replace')[-1500:]}")
    print("     " + (re.search(r"PHP \S+", said) or re.search(r"$", said)).group(0))
    tests = re.search(r"Tests:\s+(\d+) passed \((\d+) assertions\)", said)
    check("php artisan test passes", tests and "failed" not in tests.group(0), " ".join(tests.group(0).split()) if tests else said[-2500:])
    for line in re.findall(r".*(?:refused|filled).*", said):
        print("     race check: " + " ".join(line.split()))
    check("scripts/check.sh passes: tests, race checks, door script, QR decode, scans over HTTP",
          "check exit 0" in said and "CHECK PASSED" in said, "" if "CHECK PASSED" in said else said[-2000:])
    audit = re.search(r"No security vulnerability advisories found|Found \d+ security vulnerability advisor\S+", said)
    check("composer audit finds no advisories", audit and audit.group(0).startswith("No"), audit.group(0) if audit else said[-400:])
    if bench:
        print(said[said.find("== bench 300 1"):][:3500])


def sign_in(page, base, email):
    page.goto(base + "/login")
    page.fill("input[name=email]", email)
    page.fill("input[name=password]", PASSWORD)
    with page.expect_navigation():
        page.click("form button:has-text('Sign in')")


def qr_video(png, folder):
    """A few seconds of video of the QR picture on a white page, for Chrome's fake camera."""
    video = folder / "qr.y4m"
    made = subprocess.run([shutil.which("ffmpeg") or "ffmpeg", "-y", "-loglevel", "error", "-loop", "1", "-i", str(png), "-t", "3", "-r", "10",
                           "-vf", "scale=400:400:flags=neighbor,pad=640:480:(ow-iw)/2:(oh-ih)/2:white,format=yuv420p", str(video)],
                          capture_output=True, timeout=120)
    return video if made.returncode == 0 else None


def live_app(p):
    subprocess.run(["docker", "rm", "-f", LIVE], capture_output=True, timeout=60)
    script = COPY + " && composer install -q --no-interaction --no-dev --optimize-autoloader && " + PRODUCTION + " && " + SERVER.format(addr="0.0.0.0:8000")
    started = subprocess.run(["docker", "run", "-d", "--name", LIVE, "-p", f"127.0.0.1:{PORT}:8000", "-v", f"{ROOT}:/src:ro", "-v", CACHE, IMAGE, "bash", "-c", script],
                             capture_output=True, timeout=300)
    if started.returncode:
        check("the app starts in Docker", False, started.stderr.decode(errors="replace")[-300:])
        return
    base = f"http://127.0.0.1:{PORT}"
    folder = pathlib.Path(tempfile.mkdtemp(prefix="boleteria-"))
    browsers = []
    try:
        up = False
        for _ in range(600):
            try:
                up = urllib.request.urlopen(base + "/up", timeout=2).status == 200
                break
            except OSError:
                running = subprocess.run(["docker", "inspect", "-f", "{{.State.Running}}", LIVE], capture_output=True, timeout=30)
                if running.stdout.strip() != b"true":
                    break
                time.sleep(1)
        check("the app starts in production mode in Docker", up)
        if not up:
            print(subprocess.run(["docker", "logs", LIVE], capture_output=True, timeout=60).stdout.decode(errors="replace")[-1500:])
            return
        problems = []
        browser = p.chromium.launch(channel="chrome", headless=True)
        browsers.append(browser)
        page = browser.new_page(viewport={"width": 1100, "height": 900})
        page.on("pageerror", lambda e: problems.append(str(e)))
        page.goto(base + "/")
        events = page.locator(f"a[href*='/events/']").count()
        check("the event list shows the demo events", events >= 8, f"{events} links to events")
        page.screenshot(path=ROOT / "docs" / "events.png")

        page.goto(base + f"/events/{SLUG}")
        page.fill("input[name=buyer_name]", "See It Run")
        page.fill("input[name=buyer_email]", "see-it-run@example.com")
        if page.locator("select[name=quantity]").count():
            page.select_option("select[name=quantity]", "2")
        else:
            page.fill("input[name=quantity]", "2")
        with page.expect_navigation():
            page.click("button:has-text('Get tickets')")
        order_url = page.url
        tickets = page.locator("section.ticket")
        drawn = page.locator("section.ticket .qr svg").count()
        check("buying 2 tickets through the form shows 2 tickets with a QR code each", tickets.count() == 2 and drawn == 2,
              f"{order_url[len(base):]}, {tickets.count()} tickets, {drawn} QR codes")
        printed = tickets.nth(1).locator("p.code").inner_text().strip()
        second = re.search(r"#(\d+)", tickets.nth(1).inner_text()).group(1)
        tickets.nth(0).locator(".qr").screenshot(path=folder / "qr.png")
        page.screenshot(path=ROOT / "docs" / "tickets.png", full_page=True)

        video = qr_video(folder / "qr.png", folder)
        check("ffmpeg turns the first ticket's QR code into a video for the fake camera", video is not None)
        if not video:
            return
        camera = p.chromium.launch(channel="chrome", headless=True, args=[
            "--use-fake-ui-for-media-stream", "--use-fake-device-for-media-stream", f"--use-file-for-fake-video-capture={video}"])
        browsers.append(camera)
        context = camera.new_context(viewport={"width": 600, "height": 1000})
        context.grant_permissions(["camera"], origin=base)
        door = context.new_page()
        door.on("pageerror", lambda e: problems.append(str(e)))
        sign_in(door, base, "door@example.com")
        door.goto(base + f"/staff/door/{SLUG}")
        before = int(door.inner_text("#admitted"))
        door.wait_for_function("document.getElementById('camera-status').textContent.startsWith('Camera on')", timeout=20000)
        reader = door.inner_text("#camera-status")
        door.wait_for_function("document.getElementById('result-title').textContent !== 'Ready'", timeout=20000)
        first = door.inner_text("#result-title")
        after = int(door.inner_text("#admitted"))
        check("the door page reads the QR code from the camera and lets the person in", first == "Let in" and after == before + 1,
              f"{reader} {first}: {door.inner_text('#result-detail')}; inside {before} to {after}")
        door.screenshot(path=ROOT / "docs" / "door-let-in.png")
        # The page ignores the same code for a moment, then reads it again from the camera.
        door.wait_for_function("document.getElementById('result-title').textContent === 'Already used'", timeout=20000)
        check("the same ticket shown again says Already used", True, door.inner_text("#result-detail"))
        if RECORD:
            door.screenshot(path=str(pathlib.Path(RECORD) / "door-already-used.png"))

        # The second ticket's printed code, typed: the camera still sees the first ticket, so the answer is
        # recognised by the second ticket's number.
        door.fill("#manual-code", printed)
        door.click("#manual button")
        # The camera answer comes back within moments, so title and detail are read together when the answer shows.
        try:
            typed = door.wait_for_function(
                "(() => { const d = document.getElementById('result-detail').textContent;"
                f" return d.includes('#{second} ') && [document.getElementById('result-title').textContent, d]; }})()",
                timeout=10000).json_value()
        except Exception:
            typed = ["no answer for this ticket", door.inner_text("#result-detail")]
        check("the code printed under the second QR code, typed in the code box, lets that person in",
              typed[0] == "Let in", f"typed {printed!r}: {typed[0]}, {typed[1]}")

        page.goto(order_url)
        badge = page.locator("section.ticket").nth(0).locator(".badge").inner_text()
        check("the ticket page now marks the first ticket as used", badge.startswith("Used"), badge)
        check("no script errors", not problems, "; ".join(problems))
    finally:
        for b in browsers:
            b.close()
        shutil.rmtree(folder, ignore_errors=True)
        subprocess.run(["docker", "rm", "-f", LIVE], capture_output=True, timeout=60)


def main():
    if build_image():
        docker_checks("--bench" in sys.argv)
        (ROOT / "docs").mkdir(exist_ok=True)
        with sync_playwright() as p:
            live_app(p)
    print(sum(results), "of", len(results))
    return 0 if all(results) else 1


if __name__ == "__main__":
    sys.exit(main())
