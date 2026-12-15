"""Draws the six figures this report uses.

Figure numbers live here and nowhere else, so that moving one in the report is
one edit rather than six.
"""

from controlkit import (
    INK, LOOP, PAPER, QUIET, RULE, STOP, WELL, W, HEAD, MONO,
    arc, box, hair, head, key, label, line, note, panel, ring, rows, stack, svg, tag, write,
)

NUMBERS = {
    "platform": 1,
    "loop": 2,
    "twoorders": 3,
    "pipeline": 6,
    "watch": 9,
    "prototype": 10,
}


def platform():
    """Figure 1: six services, one thing they all read, and no commands."""
    h = 566
    b = []
    b.append(head(56, "Target architecture: six controllers, one thing they read",
                  "No service sends another an instruction. Every line here is a read or a hint.",
                  NUMBERS["platform"]))

    b.append(f'<rect x="38" y="104" width="{W - 76}" height="348" fill="none" stroke="{RULE}"/>')
    b.append(tag(48, 122, "MaltaShop platform"))

    b.append(box(62, 136, 200, 52, "Storefront", ("web and mobile",)))
    b.append(box(278, 136, 200, 52, "Partner API", ("30 retailers, scoped tokens",)))
    b.append(box(620, 136, 198, 52, "Recommendation", ("the data team's model",)))

    # The order service: the one place the desired state lives.
    b.append(box(62, 212, 416, 64, "order-service",
                 ("intent     FULFIL or CANCEL   <- the spec",
                  "facts{}    what each controller reports   <- the status"),
                 accent=LOOP))
    b.append(box(620, 212, 198, 64, "projection-service",
                 ("a cursor, not a queue", "GET /events?after=<seq>")))

    # Two reads in, one read out: nothing on this figure is a command.
    b.append(line(162, 188, 162, 212, stroke=INK))
    b.append(line(378, 188, 378, 212, stroke=INK))
    b.append(line(620, 244, 478, 244, stroke=INK))
    b.append(label(549, 238, "reads", size=8.5, fill=QUIET, anchor="middle"))
    b.append(line(719, 212, 719, 188, stroke=INK))
    b.append(label(731, 196, "pulls on its", size=8.5, fill=QUIET))
    b.append(label(731, 207, "own schedule", size=8.5, fill=QUIET))

    # The four controllers.
    controllers = [
        (128, "inventory", ("hold / release", "schema: stock")),
        (248, "payment", ("authorise / void", "schema: auths")),
        (368, "loyalty", ("award / revoke", "schema: points")),
        (488, "notification", ("send once, per kind", "schema: messages")),
    ]
    for cx, name, under in controllers:
        b.append(line(cx, 288, cx, 308, stroke=INK))
        b.append(line(cx, 288, cx, 270, stroke=INK))
        b.append(ring(cx, 330, name, under, state="rest"))
    b.append(label(548, 288, "each one reads the order", size=8.5, fill=QUIET))
    b.append(label(548, 299, "and reports its own state", size=8.5, fill=QUIET))

    # The broker: one dashed wire carrying one field. The stubs start below
    # the controllers' captions so that nothing crosses a word.
    for cx, *_ in controllers:
        b.append(hair(cx, 398, cx, 418, stroke=QUIET, width=1.2, dash="3 3"))
    b.append(hair(80, 418, 800, 418, stroke=QUIET, width=1.4, dash="4 4"))
    b.append(label(80, 436, 'pub/sub  order-changed   {"order_id": "..."}  -- a hint, never a command',
                   size=9, fill=QUIET, family=MONO))

    # Outside MaltaShop. Not joined by a line: who calls them is written down,
    # which is one fewer line crossing the figure to say the same thing.
    b.append(box(62, 476, 230, 50, "Card acquirer",
                 ("payment calls it, synchronously", "tokens only; no card data here"), fill=WELL))
    b.append(box(308, 476, 230, 50, "E-mail provider",
                 ("notification calls it", "one HTTP call, off the hot path"), fill=WELL))

    b.append(key(576, 490, [
        ("rest", "a controller: reads two states, takes one step"),
        ("read", "a read. There is no other kind of call between services."),
        ("hint", "a hint that an order may have changed"),
    ]))
    return svg(h, "".join(b), "Target architecture")


def loop():
    """Figure 2: the control loop, and the eleven rules that use it."""
    h = 560
    b = []
    b.append(head(56, "What every service does, and the whole of what it decides",
                  "Three questions about one order. The third is a pure function and is where the design lives.",
                  NUMBERS["loop"]))

    # The cycle. Nodes at the top, lower left and lower right; the arcs stop
    # short of each node so that no head lands on a circle.
    import math
    cx, cy, r = 232, 248, 88
    nodes = [
        (-90, "WHAT IS WANTED", ("GET /orders/{id}", "intent, and everybody's facts"), "above"),
        (30, "WHAT I HOLD", ("one row in my own schema", "and in nobody else's"), "below"),
        (150, "ONE STEP", ("the single action that", "closes the difference"), "below"),
    ]
    for i in range(3):
        a0 = nodes[i][0] + 15
        a1 = nodes[(i + 1) % 3][0] - 15
        if a1 < a0:
            a1 += 360
        b.append(arc(cx, cy, r, start=a0, end=a1, stroke=LOOP, width=1.8))

    for angle, title, lines, where in nodes:
        a = math.radians(angle)
        px, py = cx + r * math.cos(a), cy + r * math.sin(a)
        b.append(f'<circle cx="{px:.0f}" cy="{py:.0f}" r="7.5" fill="{PAPER}" stroke="{LOOP}" stroke-width="2.5"/>')
        if where == "above":
            b.append(label(px, py - 46, title, size=10.5, fill=INK, weight="600",
                           anchor="middle", family=HEAD, spacing=0.7))
            b.append(stack(px, py - 32, lines, size=8.5, leading=11, anchor="middle"))
        else:
            # Far enough below that the arc arriving at this node does not
            # put an arrowhead through the word.
            b.append(label(px, py + 46, title, size=10.5, fill=INK, weight="600",
                           anchor="middle", family=HEAD, spacing=0.7))
            b.append(stack(px, py + 60, lines, size=8.5, leading=11, anchor="middle"))

    b.append(label(cx, cy - 2, "ONE ORDER", size=11, fill=LOOP, weight="600",
                   anchor="middle", family=HEAD, spacing=1.4))
    b.append(label(cx, cy + 14, "one pass", size=9, fill=QUIET, anchor="middle"))

    b.append(hair(44, 412, 432, 412))
    b.append(stack(44, 432, [
        "A pass takes one step and then stops. A crash between two",
        "passes costs nothing, because there is no progress to lose:",
        "only a difference, which is still there when the service",
        "comes back and is closed on the next pass.",
    ], size=9, leading=13))
    b.append(label(44, 498, "lib/Loop.php, 60 lines", size=9, fill=QUIET, family=MONO))

    # The rules, as a table.
    b.append(panel(470, 112, 372, 300, "THE WHOLE OF WHAT EACH ONE DECIDES"))
    b.append(rows(482, 158, [
        ("inventory", "nothing held yet  ->  HOLD"),
        ("", "cancelled, still held  ->  RELEASE"),
        ("payment", "goods held, no auth  ->  AUTHORISE"),
        ("", "cancelled, authorised  ->  VOID"),
        ("loyalty", "payment authorised  ->  AWARD"),
        ("", "cancelled, awarded  ->  REVOKE"),
        ("notification", "all three done  ->  CONFIRMATION"),
        ("", "cancelled, not yet told  ->  CANCELLATION"),
        ("order", "a refusal reported  ->  CANCEL"),
        ("", "everybody finished  ->  SETTLE"),
        ("projection", "settled, not projected  ->  PROJECT"),
    ], w=348, leading=22, size=9.5))
    b.append(hair(482, 390, 830, 390))
    b.append(note(482, 404, [
        "Eleven rules. Nothing else in the platform decides anything, and none of",
        "them reads a clock, a database or the network, so all eleven are unit tests.",
    ]))

    b.append(panel(470, 428, 372, 82, "THE ONLY ORDERING IN THE CHECKOUT"))
    b.append(label(482, 474, "if ($desired->fact('inventory') !== 'HELD')",
                   size=9.5, fill=INK, family=MONO))
    b.append(label(482, 490, "    return null;   // payment/src/Rules.php",
                   size=9.5, fill=QUIET, family=MONO))
    return svg(h, "".join(b), "The control loop")


def twoorders():
    """Figure 3: the same five controllers, two outcomes, no sequence."""
    h = 486
    b = []
    b.append(head(56, "Two orders, and no sequence in either",
                  "Each column is what every service held at that moment. Nothing was sent; everything was read.",
                  NUMBERS["twoorders"]))

    services = ["order", "inventory", "payment", "loyalty", "notification"]
    PITCH = 58
    FIRST = 88

    def table(x, y, title, sub, columns, accent=LOOP, rule_w=404):
        out = [label(x, y, title, size=10.5, fill=accent, weight="600", family=HEAD, spacing=0.8, upper=True)]
        out.append(label(x, y + 14, sub, size=8.5, fill=QUIET))
        top = y + 32
        for i, service in enumerate(services):
            yy = top + 20 + i * 23
            out.append(label(x, yy, service, size=8.5, fill=QUIET, family=MONO))
            out.append(hair(x, yy + 7, x + rule_w, yy + 7))
        for c, (when, states) in enumerate(columns):
            colx = x + FIRST + c * PITCH
            out.append(label(colx, top + 2, when, size=8, fill=QUIET, anchor="middle", family=HEAD, upper=True))
            out.append(hair(colx - 26, top + 8, colx + 26, top + 8, stroke=RULE))
            for i, service in enumerate(services):
                yy = top + 20 + i * 23
                state = states.get(service)
                if state is None:
                    out.append(label(colx, yy, "\u00b7", size=11, fill=RULE, anchor="middle", family=MONO))
                    continue
                undone = state in ("DECLINED", "CANCEL", "CANCELLED", "RELEASED", "REVOKED")
                out.append(label(colx, yy, state, size=7.5,
                                 fill=STOP if undone else INK, anchor="middle", family=MONO))
        return "".join(out)

    b.append(table(44, 112, "An order that goes through", "822.00 EUR, three lines, 164 points", [
        ("placed", {"order": "PENDING"}),
        ("+155 ms", {"order": "PENDING", "inventory": "HELD"}),
        ("+413 ms", {"order": "PENDING", "inventory": "HELD", "payment": "AUTH"}),
        ("+606 ms", {"order": "PENDING", "inventory": "HELD", "payment": "AUTH", "loyalty": "AWARDED"}),
        ("+905 ms", {"order": "PENDING", "inventory": "HELD", "payment": "AUTH", "loyalty": "AWARDED",
                     "notification": "SENT"}),
        ("+1004 ms", {"order": "CONFIRMED", "inventory": "HELD", "payment": "AUTH", "loyalty": "AWARDED",
                      "notification": "SENT"}),
    ]))

    b.append(table(466, 112, "The same order, cancelled after it was confirmed",
                   "One column changes in the order service. Nothing is sent.", [
        ("confirmed", {"order": "CONFIRMED", "inventory": "HELD", "payment": "AUTH", "loyalty": "AWARDED",
                       "notification": "SENT"}),
        ("intent", {"order": "CANCEL", "inventory": "HELD", "payment": "AUTH", "loyalty": "AWARDED",
                    "notification": "SENT"}),
        ("+174 ms", {"order": "CANCEL", "inventory": "RELEASED", "payment": "VOIDED", "loyalty": "REVOKED",
                     "notification": "SENT+1"}),
        ("+233 ms", {"order": "CANCELLED", "inventory": "RELEASED", "payment": "VOIDED", "loyalty": "REVOKED",
                     "notification": "SENT+1"}),
    ], accent=STOP, rule_w=288))

    b.append(hair(44, 290, W - 44, 290))
    b.append(panel(44, 304, 388, 108, "WHAT IS NOT IN THE LEFT TABLE"))
    b.append(stack(56, 344, [
        "No step number, no next-step field, no saga log, and no row that",
        "says where a checkout had got to. The order service holds one",
        "column saying what is wanted. Everything else on the left is",
        "somebody's own state, read back by whoever needed it.",
    ], size=9, leading=13))

    b.append(panel(466, 304, 376, 108, "WHAT IS NOT IN THE RIGHT TABLE"))
    b.append(stack(478, 344, [
        "No compensating transaction, and no message saying 'release the",
        "stock'. Three services noticed they were holding something for",
        "an order nobody wants. The code that does it is the same code",
        "that put it there, read in the other direction.",
    ], size=9, leading=13))

    b.append(note(44, 440, [
        "Both sets of times are read off one run of the platform in docker-compose.yml, not estimated. On the right, the four",
        "controllers acted at 13077, 13077, 13079 and 13081 ms on the same clock -- within four milliseconds of each other,",
        "because none of them was waiting for any of the others.",
    ]))
    return svg(h, "".join(b), "Two orders")


def pipeline():
    """Figure 5: six stages, one gate, one approval."""
    h = 486
    b = []
    b.append(head(56, "One commit to production in about sixteen minutes",
                  "Six stages and an approval. Nothing is rebuilt after stage three.",
                  NUMBERS["pipeline"]))

    stages = [
        (120, "lint", "every file parses"),
        (244, "test", "112 tests"),
        (368, "build", "one image, 149 MB"),
        (492, "smoke", "70 assertions"),
        (616, "staging", "six services, six jobs"),
        (760, "production", "ten per cent first"),
    ]
    b.append(hair(74, 178, 786, 178, stroke=INK, width=1.6))
    b.append(f'<path d="M786 178 L779 174 L779 182 Z" fill="{INK}"/>')
    b.append(f'<circle cx="74" cy="178" r="5" fill="none" stroke="{INK}" stroke-width="1.6"/>')
    b.append(label(74, 158, "git push", size=9, fill=QUIET, anchor="middle", family=HEAD, upper=True))
    for x, name, under in stages:
        b.append(f'<circle cx="{x}" cy="178" r="13" fill="{PAPER}" stroke="{LOOP}" stroke-width="2"/>')
        b.append(f'<circle cx="{x}" cy="178" r="4" fill="{LOOP}"/>')
        b.append(label(x, 152, name, size=10.5, fill=INK, weight="600", anchor="middle",
                       family=HEAD, spacing=0.6, upper=True))
        b.append(label(x, 206, under, size=8.5, fill=QUIET, anchor="middle"))

    # The approval, as a bar across the line rather than a box over it.
    b.append(f'<path d="M684 164 V192 M692 164 V192" stroke="{STOP}" stroke-width="2.5"/>')
    b.append(label(688, 230, "a person", size=8.5, fill=STOP, anchor="middle"))
    b.append(label(688, 242, "holds it here", size=8.5, fill=STOP, anchor="middle"))

    # The return leg, routed below the captions so it crosses no word.
    b.append(f'<path d="M492 196 V266 H120 V226" stroke="{STOP}" stroke-width="1.6" fill="none"/>')
    b.append(f'<path d="M120 224 L116 232 L124 232 Z" fill="{STOP}"/>')
    b.append(label(306, 286, "a failed assertion sends the commit back, and nothing is pushed",
                   size=9, fill=STOP, anchor="middle", style="italic"))

    b.append(panel(44, 316, 388, 134, "WHAT EACH STAGE COSTS"))
    b.append(rows(56, 358, [
        ("lint + test", "0 min 50 s"),
        ("one image", "2 min 40 s"),
        ("smoke on compose", "2 min 10 s"),
        ("staging, then ten per cent", "4 min 20 s"),
        ("total, p50", "about 16 min"),
    ], w=364, leading=19))

    b.append(panel(448, 316, 394, 134, "WHAT IS PROMOTED"))
    b.append(rows(460, 358, [
        ("built", "once, on the commit"),
        ("tagged", "the commit sha, never latest"),
        ("staging", "that digest"),
        ("production", "that digest, 10% first"),
        ("rollback", "traffic to the last revision, 20 s"),
    ], w=370, leading=19))

    b.append(note(44, 468, [
        "The stage costs are estimates for Cloud Build. What is measured is scripts/run_pipeline.sh, which runs the same five",
        "stages on a laptop with a warm build cache in 37 seconds.",
    ]))
    return svg(h, "".join(b), "The pipeline")


def watch():
    """Figure 7: what is measured, and what somebody does about it."""
    h = 470
    b = []
    b.append(head(56, "What is measured, and what is done about it",
                  "Two objectives, because availability alone cannot see an order that is converging too slowly.",
                  NUMBERS["watch"]))

    b.append(panel(44, 112, 388, 164, "THE TWO OBJECTIVES"))
    b.append(rows(56, 158, [
        ("availability", "99.9% of checkouts accepted"),
        ("convergence", "99.99% settled within 5 min"),
        ("error budget", "43 minutes a month"),
        ("measured by", "stuck orders, per service"),
        ("alert, fast burn", "2% of the budget in 1 hour"),
        ("alert, slow burn", "5% in 6 hours"),
    ], w=364, leading=19))

    b.append(panel(448, 112, 394, 164, "WHERE EACH NUMBER COMES FROM"))
    b.append(rows(460, 158, [
        ("orders accepted", "the order service's own log"),
        ("time to converge", "settled_at minus created_at"),
        ("stuck", "open longer than 5 minutes"),
        ("parked", "five failed attempts, then a human"),
        ("sweep cost", "8.2 transactions a second, idle"),
        ("everything", "one JSON line per event, to stdout"),
    ], w=370, leading=19))

    b.append(label(44, 316, "What the on-call engineer actually does", size=11, fill=INK,
                   weight="600", family=HEAD, spacing=0.8, upper=True))
    steps = [
        (120, "page", "convergence burning fast"),
        (320, "one query", "stuck orders, grouped by service"),
        (520, "the service", "it is always one of six"),
        (720, "its last error", "stored on the row"),
    ]
    b.append(hair(66, 372, 760, 372, stroke=INK, width=1.6))
    b.append(f'<path d="M760 372 L753 368 L753 376 Z" fill="{INK}"/>')
    for x, name, under in steps:
        b.append(f'<circle cx="{x}" cy="372" r="11" fill="{PAPER}" stroke="{LOOP}" stroke-width="2"/>')
        b.append(f'<circle cx="{x}" cy="372" r="3.5" fill="{LOOP}"/>')
        b.append(label(x, 352, name, size=9.5, fill=INK, weight="600", anchor="middle",
                       family=HEAD, spacing=0.5, upper=True))
        b.append(label(x, 396, under, size=8.5, fill=QUIET, anchor="middle"))
    b.append(note(44, 424, [
        "There is no distributed trace here, and for this design there is little to trace: almost nothing",
        "is a synchronous call. What there is instead is one row per order per service saying what that",
        "service is holding and when it last tried, which is the question an incident actually asks.",
    ]))
    return svg(h, "".join(b), "What is measured")


def prototype():
    """Figure 10: what one command starts, and what has to pass."""
    h = 438
    b = []
    b.append(head(56, "What one command starts, and what must pass before anything ships",
                  "Fourteen containers, six of which are control loops, from one image.",
                  NUMBERS["prototype"]))

    pairs = [
        (62, "order", "9780"), (196, "inventory", "9781"), (330, "payment", "9782"),
        (464, "loyalty", "9783"), (598, "notification", "9784"), (732, "projection", "9785"),
    ]
    for x, name, port in pairs:
        b.append(box(x, 112, 118, 46, name, (f"localhost:{port}",)))
        b.append(f'<rect x="{x}" y="170" width="118" height="34" fill="none" stroke="{LOOP}" stroke-width="1.2" stroke-dasharray="4 3"/>')
        b.append(label(x + 59, 191, "control loop", size=9, fill=LOOP, anchor="middle",
                       family=HEAD, spacing=0.6, upper=True))
    b.append(label(44, 228, "one image, two environment variables, twelve entry points",
                   size=9, fill=QUIET, style="italic"))

    b.append(box(196, 248, 240, 44, "postgres 17", ("6 schemas, 6 roles, 1 cluster",)))
    b.append(box(464, 248, 240, 44, "pub/sub emulator", ("1 topic, 6 subscriptions",)))

    b.append(panel(44, 312, 440, 108, "WHAT IS CHECKED, AND BY WHAT"))
    b.append(rows(56, 352, [
        ("php -l", "every file, stage 1"),
        ("phpunit", "112 tests, 313 assertions"),
        ("smoke.sh", "70 assertions, including the broker off"),
    ], w=416, leading=19))

    b.append(panel(500, 312, 342, 108))
    for i, (value, caption) in enumerate((
        ("149 MB", "one image, six services"),
        ("112 / 70", "unit tests / smoke assertions"),
        ("0", "parked orders"),
    )):
        x = 512 + i * 112
        b.append(label(x, 352, value, size=17, fill=LOOP, weight="600", family=HEAD))
        b.append(stack(x, 372, caption.split(" / "), size=8.5, leading=11))
    return svg(h, "".join(b), "The prototype")


if __name__ == "__main__":
    print("drawing:")
    write("platform", platform())
    write("loop", loop())
    write("twoorders", twoorders())
    write("pipeline", pipeline())
    write("watch", watch())
    write("prototype", prototype())
