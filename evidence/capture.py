#!/usr/bin/env python3
"""Runs the demonstration behind Sections 2 and 6 and saves the evidence.

    python3 evidence/capture.py

Every screenshot is the real output of the command printed above it, and the
same text is kept as plain text in evidence/transcripts/, so a reader who would
rather read than squint at an image can. Needs Docker, curl, jq and Playwright.

Capture four is the one the version's argument rests on. A confirmed order is
cancelled by support, which writes one column. Nobody is then told to undo
anything: the four controllers notice the gap between what is wanted and what
they are each holding, and close it. The log table in that shot shows them
acting within four milliseconds of each other, because none of them is waiting
for any of the others.
"""
import html
import json
import re
import subprocess
import time
import uuid
from pathlib import Path

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parent.parent
TRANSCRIPTS = ROOT / "evidence" / "transcripts"
SHOTS = ROOT / "evidence" / "screenshots"

ORDER = "http://localhost:9780"
INVENTORY = "http://localhost:9781"
PAYMENT = "http://localhost:9782"
LOYALTY = "http://localhost:9783"
NOTIFICATION = "http://localhost:9784"
PROJECTION = "http://localhost:9785"

# One armchair, one rug and two cushions: 52400 + 23900 + 2 x 2950 = 82200
# cents, which is EUR 822.00 and so 164 points at one per five euro.
BASKET = ('{"customer_id":"MT-H-9120","lines":['
          '{"sku":"ARM-VELVET","quantity":1},{"sku":"RUG-WOOL-200","quantity":1},'
          '{"sku":"CUSH-LINEN","quantity":2}]}')
# Four linen cushions, 11800 cents. Small, so that the broker-off shot is about
# the sweep rather than about the money.
SMALL = '{"customer_id":"MT-H-9120","lines":[{"sku":"CUSH-LINEN","quantity":4}]}'

# A light console, drawn on the same blueprint ground as the figures, in the
# same ink, loop-blue and stop-magenta. Magenta marks the line worth reading;
# green marks a check that passed. Nothing shouts.
CONSOLE = """<!doctype html><html><head><meta charset="utf-8"><style>
 body {{ margin:0; padding:22px; background:#ffffff; }}
 .shell {{ width:{width}px; background:#EEF3F6; border:1px solid #C3CDD3; }}
 .rail {{ height:30px; background:#E2E9ED; border-bottom:1px solid #C3CDD3;
          display:flex; align-items:center; padding:0 14px; }}
 .mark {{ width:10px; height:10px; margin-right:12px; flex:none; position:relative; }}
 .mark:before, .mark:after {{ content:''; position:absolute; background:#6E7C85; }}
 .mark:before {{ left:4px; top:0; width:2px; height:10px; }}
 .mark:after {{ top:4px; left:0; height:2px; width:10px; }}
 .what {{ color:#6E7C85; font:11px/1 'Avenir Next Condensed', 'Avenir Next', sans-serif;
          letter-spacing:1.6px; text-transform:uppercase; font-weight:600; }}
 pre {{ margin:0; padding:15px 18px 18px; color:#263238;
        font:13px/1.55 'PT Mono', Menlo, monospace; white-space:pre-wrap;
        word-break:break-all; }}
 .cmd {{ color:#3B3F8C; font-weight:700; }}
 .hl {{ color:#A32952; font-weight:700; }}
 .ok {{ color:#2F6B4F; }}
 .dim {{ color:#6E7C85; }}
</style></head><body><div class="shell"><div class="rail">
 <span class="mark"></span><span class="what">{title}</span></div>
 <pre>{body}</pre></div></body></html>"""

ANSI = re.compile(r"\x1b\[[0-9;]*m")


def sh(command, check=True):
    """Runs a command and returns its output with colour codes stripped, so the
    transcript is plain text and the screenshot does its own highlighting."""
    result = subprocess.run(["bash", "-c", command], cwd=ROOT, text=True,
                            stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
    if check and result.returncode != 0:
        raise SystemExit(f"command failed: {command}\n{result.stdout}")
    return ANSI.sub("", result.stdout).rstrip("\n")


class Console:
    def __init__(self, browser):
        self.browser = browser

    def capture(self, name, title, commands, highlight=None, width=1020):
        rows = []
        for command in commands:
            rows.append(f"$ {command}")
            output = sh(command, check=False)
            if output:
                rows.append(output)
            rows.append("")
        text = "\n".join(rows).rstrip("\n")
        (TRANSCRIPTS / f"{name}.txt").write_text(text + "\n", encoding="utf-8")

        lines = []
        for row in text.splitlines():
            if row.startswith("$ "):
                lines.append(f'<span class="cmd">{html.escape(row)}</span>')
            elif row.strip().startswith(("ok ", "pass", "stage ")):
                lines.append(f'<span class="ok">{html.escape(row)}</span>')
            else:
                lines.append(html.escape(row))
        body = "\n".join(lines)
        for mark in ([highlight] if isinstance(highlight, str) else (highlight or [])):
            # Bounded, because highlighting RELEASE inside RELEASED leaves a
            # stray letter in ink and reads as a rendering fault.
            escaped = html.escape(mark)
            pattern = re.compile(r"(?<![A-Za-z0-9_])" + re.escape(escaped) + r"(?![A-Za-z0-9_])")
            body = pattern.sub(f'<span class="hl">{escaped}</span>', body)

        page = self.browser.new_page(device_scale_factor=2,
                                     viewport={"width": width + 48, "height": 420})
        page.set_content(CONSOLE.format(width=width, title=html.escape(title), body=body))
        page.locator(".shell").screenshot(path=str(SHOTS / f"{name}.png"))
        page.close()
        print(f"  saved {name}")
        return text


def place(basket, key):
    return json.loads(sh(f"curl -sS -X POST {ORDER}/orders -H 'content-type: application/json' "
                         f"-H 'idempotency-key: {key}' -d '{basket}'"))


def settle(order_id, state, tries=160):
    for _ in range(tries):
        if sh(f"curl -sS {ORDER}/orders/{order_id} | jq -r .state", check=False) == state:
            return
        time.sleep(0.25)
    raise SystemExit(f"{order_id} never reached {state}")


def acted(order_id, limit=12):
    """The acted lines for one order, from every container, sorted by the clock
    rather than by service: the question being answered is what happened, and
    in what order."""
    return ("docker compose logs --no-log-prefix 2>/dev/null | grep " + order_id +
            " | jq -c 'select(.event == \"reconcile.acted\" or .event == \"order.settled\" "
            "or .event == \"order.cancelled\")' | jq -s -r "
            r"""'sort_by(.time)[] | "\(.time[11:23])  \(.service|.[0:12]|(. + "            ")[0:12])  """
            r"""\(.action // .event)"'""" + f" | head -{limit}")


def main():
    TRANSCRIPTS.mkdir(parents=True, exist_ok=True)
    SHOTS.mkdir(parents=True, exist_ok=True)
    print("starting a fresh platform ...")
    sh("docker compose down -v --remove-orphans", check=False)
    sh("docker compose up -d --build", check=False)
    sh("bash scripts/wait_ready.sh")
    # wait_ready.sh is satisfied as soon as every service answers; Docker's own
    # health checks take a few seconds longer, and the first shot is a shot of
    # the platform settled rather than of it starting.
    for _ in range(60):
        if "starting" not in sh("docker compose ps --format '{{.Status}}'", check=False):
            break
        time.sleep(1)

    run = uuid.uuid4().hex[:6]

    with sync_playwright() as playwright:
        browser = playwright.chromium.launch()
        term = Console(browser)

        # Figure 10, Section 6.1: what one command starts. Six services, six
        # control loops, one image.
        term.capture("01_compose_up", "fourteen containers, six of them control loops", [
            "docker compose ps --format 'table {{.Service}}\\t{{.Status}}' | cut -c1-74",
            "docker image ls --filter reference='maltashop/reconciler*' "
            "--format '{{.Repository}}:{{.Tag}}  {{.Size}}'"],
            highlight=["loop"], width=880)

        # Figure 2, Section 2.1: the gap, at the moment it opens. The order
        # exists and is wanted; nothing has been asked of anybody.
        order = place(BASKET, f"shot-{run}")
        order_id = order["order_id"]
        term.capture("02_place", "an order is a row saying what is wanted", [
            f"curl -sS {ORDER}/orders/{order_id} "
            "| jq '{order_id, intent, state, total_cents}'",
            # Asked separately, because the gap is between services rather
            # than inside one document. Nobody has been told to do anything.
            "for pair in inventory:9781 payment:9782 loyalty:9783 notification:9784; do "
            "printf '  %-13s says %s\\n' \"${pair%%:*}\" "
            "\"$(curl -sS http://localhost:${pair##*:}/orders/" + order_id +
            " | jq -r .state)\"; done"],
            highlight=["\"FULFIL\"", "\"PENDING\"", "says NONE"], width=960)

        # Figure 3, Section 2.2: the same order a second later. Nobody was
        # instructed; four controllers each closed their own gap.
        settle(order_id, "CONFIRMED")
        term.capture("03_converged", "a second later, with no instruction sent", [
            f"curl -sS {ORDER}/orders/{order_id} "
            "| jq '{intent, state, facts: (.facts | map_values(.state))}'",
            f"curl -sS {LOYALTY}/points/MT-H-9120 | jq '{{customer_id, points}}'",
            f"curl -sS {NOTIFICATION}/messages/{order_id} | jq -r '.messages[] | .kind'",
            acted(order_id, 8)],
            highlight=["\"CONFIRMED\"", "164", "HOLD", "AUTHORISE", "AWARD", "SEND"],
            width=1020)

        # Figure 4, Sections 2.3 and 5.1: the claim the version rests on. One
        # column changes and the platform unwinds itself, with no compensating
        # command anywhere in it.
        before_held = sh(f"curl -sS {INVENTORY}/stock | jq -r "
                         "'.stock[]|select(.sku==\"ARM-VELVET\")|\"on hand \\(.on_hand), "
                         "held \\(.held), free \\(.free)\"'")
        sh(f"curl -sS -X POST {ORDER}/orders/{order_id}/cancel "
           "-H 'content-type: application/json' "
           "-d '{\"reason\":\"the customer changed their mind\"}' >/dev/null")
        settle(order_id, "CANCELLED")
        term.capture("04_cancel_late", "a confirmed order, cancelled: one column changes", [
            f"curl -sS {ORDER}/orders/{order_id} | jq '{{intent, state, reason, "
            "facts: (.facts | map_values(.state))}'",
            f"echo 'ARM-VELVET before the cancellation: {before_held}'",
            f"curl -sS {INVENTORY}/stock | jq -r '.stock[]|select(.sku==\"ARM-VELVET\")"
            "|\"ARM-VELVET after:                   on hand \\(.on_hand), "
            "held \\(.held), free \\(.free)\"'",
            f"curl -sS {LOYALTY}/points/MT-H-9120 | jq -r '\"points now \\(.points)\"'",
            f"curl -sS {NOTIFICATION}/messages/{order_id} | jq -r '.messages[] | .kind' | tr '\\n' ' '",
            acted(order_id, 18)],
            highlight=["\"CANCEL\"", "\"CANCELLED\"", "RELEASE", "VOID", "REVOKE"],
            width=1060)

        # Section 4.1: the broker is an optimisation. Stopping it costs latency
        # and nothing else, because the sweep is what makes the loop correct.
        sh("docker compose stop pubsub")
        dark = place(SMALL, f"shot-dark-{run}")["order_id"]
        started = time.time()
        settle(dark, "CONFIRMED")
        took = time.time() - started
        term.capture("05_broker_off", "the broker stopped: slower, not broken", [
            "docker compose ps -a pubsub --format '{{.Service}}  {{.Status}}'",
            f"curl -sS {ORDER}/orders/{dark} | jq '{{state, "
            "facts: (.facts | map_values(.state))}'",
            f"echo 'placed with the broker down, settled {took:.1f}s later, "
            "on the sweep alone'"],
            highlight=["\"CONFIRMED\"", "on the sweep alone"], width=980)
        sh("docker compose start pubsub")

        # Section 2.4: a repeated checkout is one order, because the key is a
        # unique constraint rather than a framework feature.
        repeat = place(BASKET, f"shot-{run}")["order_id"]
        term.capture("06_idempotent", "the same basket sent twice is one order", [
            f"echo 'first  POST, idempotency-key shot-{run}  ->  {order_id}'",
            f"echo 'second POST, idempotency-key shot-{run}  ->  {repeat}'",
            f"curl -sS {ORDER}/orders | jq '[.orders[] "
            f"| select(.order_id == \"{order_id}\")] | length'"],
            highlight=[order_id], width=980)

        # Figure 6, Section 2.5: the read model, and the cursor it is read
        # with. It is a seventh controller with no say in anything.
        for _ in range(60):
            if int(sh(f"curl -sS {PROJECTION}/events?after=0 | jq -r .count", check=False) or 0) >= 2:
                break
            time.sleep(0.25)
        term.capture("07_feed", "the read model is a controller with no vote", [
            f"curl -sS '{PROJECTION}/events?after=0&limit=2' | jq '{{after, count, next, "
            "events: [.events[] | {seq, state, total_cents, points}]}'",
            f"curl -sS {PROJECTION}/health/convergence | jq -c '{{service, counts}}'",
            f"curl -sS {ORDER}/orders/{order_id} | jq -r "
            "'\"the write path settled this order regardless: \\(.state)\"'"],
            highlight=["\"CANCELLED\"", "\"PARKED\": 0"], width=1020)

        # Section 3.2: the two boundaries this version will not let a hurried
        # team cross, each enforced by something that fails rather than by a
        # convention nobody checks. One is a SQL grant; the other is a test.
        term.capture("08_isolation", "both boundaries, enforced rather than agreed", [
            "docker compose exec -T -e PGPASSWORD=service_pw postgres "
            "psql -U inventory_svc -d maltashop "
            "-c 'SELECT count(*) FROM payment_svc.authorisations' 2>&1 | head -3",
            "docker compose exec -T -e PGPASSWORD=service_pw postgres "
            "psql -tA -U inventory_svc -d maltashop "
            "-c \"SELECT 'its own stock table has ' || count(*) || ' rows' FROM stock\"",
            "docker run --rm -v \"$PWD:/app\" -w /app php:8.3-cli-alpine "
            "php vendor/bin/phpunit --filter NoCommands --testdox --no-coverage 2>&1 "
            "| sed -n '/No Commands/,$p'"],
            highlight=["permission denied",
                       "The http client offers no way to send a command"], width=1020)

        # Figure 5, Section 3.3: the gate, run exactly as the pipeline runs it.
        term.capture("09_pipeline", "the gate every change passes", [
            "bash scripts/run_pipeline.sh 2>&1 | tail -22"],
            highlight=["112 tests", "passed, 0 failed"], width=1000)

        browser.close()
    print("evidence captured")


if __name__ == "__main__":
    main()
