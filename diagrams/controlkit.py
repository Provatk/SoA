"""A small drawing kit for this version's figures.

The visual language is a blueprint: condensed capitals, a pale cyan-grey
ground, graphite rules, and indigo for anything that is a loop. Magenta-red
is used only for a refusal, and never for decoration -- if it is red, some
part of the platform said no.

Controllers are drawn as rings because that is what they are. A ring with a
tick inside has nothing left to do; a ring with a dot inside has a step to
take. Nothing in these figures is an arrow from one service to another,
because nothing in the platform is.
"""

from __future__ import annotations

from xml.sax.saxutils import escape

W = 880  # design width; the report scales from this

# The palette. Five values, used for one thing each.
INK = "#263238"      # graphite: structure, rules, text
LOOP = "#3B3F8C"     # indigo: anything that is a control loop
STOP = "#A32952"     # magenta-red: a refusal, and nothing else
QUIET = "#6E7C85"    # secondary text
RULE = "#C3CDD3"     # hairlines
PAPER = "#EEF3F6"    # the ground
WELL = "#E2E9ED"     # a panel on the ground

HEAD = "Avenir Next Condensed"
BODY = "Avenir Next Condensed"
MONO = "PT Mono"


def svg(height: int, body: str, title: str = "") -> str:
    """Wraps the drawing, with registration marks at the corners."""
    marks = []
    for x, y in ((14, 14), (W - 14, 14), (14, height - 14), (W - 14, height - 14)):
        marks.append(
            f'<path d="M{x - 7} {y} H{x + 7} M{x} {y - 7} V{y + 7}" '
            f'stroke="{RULE}" stroke-width="1" fill="none"/>'
        )
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{height}" '
        f'viewBox="0 0 {W} {height}" role="img" aria-label="{escape(title)}">'
        f'<rect width="{W}" height="{height}" fill="{PAPER}"/>'
        + "".join(marks)
        + body
        + "</svg>"
    )


def label(x, y, text, size=11, fill=INK, weight="500", anchor="start",
          family=BODY, spacing=0.0, upper=False, style=""):
    content = escape(str(text).upper() if upper else str(text))
    extra = f' letter-spacing="{spacing}"' if spacing else ""
    styling = f' font-style="{style}"' if style else ""
    return (
        f'<text x="{x}" y="{y}" font-family="{family}" font-size="{size}" '
        f'font-weight="{weight}" fill="{fill}" text-anchor="{anchor}"{extra}{styling}>'
        f"{content}</text>"
    )


def stack(x, y, lines, size=10, leading=13, fill=QUIET, anchor="start", family=BODY, upper=False):
    return "".join(
        label(x, y + i * leading, line, size=size, fill=fill, anchor=anchor, family=family, upper=upper)
        for i, line in enumerate(lines)
    )


def hair(x1, y1, x2, y2, stroke=RULE, width=1, dash=None):
    d = f' stroke-dasharray="{dash}"' if dash else ""
    return f'<path d="M{x1} {y1} L{x2} {y2}" stroke="{stroke}" stroke-width="{width}" fill="none"{d}/>'


def head(y, title, sub, number):
    """The figure's own heading: a numbered tab, a title, a line underneath."""
    return (
        f'<rect x="38" y="{y - 13}" width="46" height="16" fill="{LOOP}"/>'
        + label(61, y - 1, f"FIG {number}", size=9, fill=PAPER, weight="600",
                anchor="middle", family=HEAD, spacing=1.2)
        + label(96, y, title, size=15, fill=INK, weight="600", family=HEAD)
        + label(96, y + 16, sub, size=10.5, fill=QUIET, family=BODY, style="italic")
        + hair(38, y + 28, W - 38, y + 28)
    )


def panel(x, y, w, h, title=None, fill=WELL):
    """A flat panel. No shadow, no rounded corner, no gradient."""
    out = f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{fill}"/>'
    if title:
        out += label(x + 12, y + 18, title, size=9.5, fill=QUIET, weight="600",
                     family=HEAD, spacing=1.1, upper=True)
        out += hair(x + 12, y + 26, x + w - 12, y + 26)
    return out


def rows(x, y, pairs, w, leading=17, size=9.5, key_family=MONO, value_fill=QUIET):
    """A two-column list: a key on the left, a value on the right."""
    out = []
    for i, (key, value) in enumerate(pairs):
        yy = y + i * leading
        out.append(label(x, yy, key, size=size, fill=INK, family=key_family))
        out.append(label(x + w, yy, value, size=size, fill=value_fill, anchor="end", family=BODY))
    return "".join(out)


def ring(cx, cy, name, under=None, state="work", r=16):
    """A controller.

    state: "work" -- a step to take, drawn as a filled core
           "rest" -- converged, drawn as a tick
           "stop" -- refused, drawn in magenta with a bar
    """
    colour = STOP if state == "stop" else LOOP
    out = [f'<circle cx="{cx}" cy="{cy}" r="{r}" fill="none" stroke="{colour}" stroke-width="2"/>']
    if state == "work":
        out.append(f'<circle cx="{cx}" cy="{cy}" r="{r - 10}" fill="{colour}"/>')
    elif state == "rest":
        out.append(
            f'<path d="M{cx - 6} {cy} l4 5 l8 -10" stroke="{colour}" stroke-width="2" '
            f'fill="none" stroke-linecap="round" stroke-linejoin="round"/>'
        )
    else:
        out.append(f'<path d="M{cx - 6} {cy} H{cx + 6}" stroke="{colour}" stroke-width="2.5"/>')
    out.append(label(cx, cy + r + 15, name, size=10, fill=INK, weight="600",
                     anchor="middle", family=HEAD, spacing=0.6, upper=True))
    if under:
        out.append(stack(cx, cy + r + 29, under, size=8.5, leading=11, anchor="middle"))
    return "".join(out)


def arc(cx, cy, r, start=0, end=300, stroke=LOOP, width=1.6, arrow=True, dash=None):
    """A feedback arc: the only kind of line that curves in these figures."""
    import math

    def point(angle):
        a = math.radians(angle)
        return cx + r * math.cos(a), cy + r * math.sin(a)

    x1, y1 = point(start)
    x2, y2 = point(end)
    large = 1 if abs(end - start) > 180 else 0
    d = f' stroke-dasharray="{dash}"' if dash else ""
    out = (
        f'<path d="M{x1:.1f} {y1:.1f} A{r} {r} 0 {large} 1 {x2:.1f} {y2:.1f}" '
        f'stroke="{stroke}" stroke-width="{width}" fill="none"{d}/>'
    )
    if arrow:
        a = math.radians(end)
        tx, ty = -math.sin(a), math.cos(a)
        nx, ny = math.cos(a), math.sin(a)
        # The base of the head sits behind the tip, along the tangent the arc
        # arrives on. Putting it in front was the first version, and it drew
        # every head detached from the line it belonged to.
        p1 = (x2 - tx * 8 - nx * 4.5, y2 - ty * 8 - ny * 4.5)
        p2 = (x2 - tx * 8 + nx * 4.5, y2 - ty * 8 + ny * 4.5)
        out += (
            f'<path d="M{x2:.1f} {y2:.1f} L{p1[0]:.1f} {p1[1]:.1f} L{p2[0]:.1f} {p2[1]:.1f} Z" '
            f'fill="{stroke}"/>'
        )
    return out


def line(x1, y1, x2, y2, stroke=INK, width=1.4, arrow=True, dash=None):
    """A straight connector with an optional head, horizontal or vertical."""
    d = f' stroke-dasharray="{dash}"' if dash else ""
    out = f'<path d="M{x1} {y1} L{x2} {y2}" stroke="{stroke}" stroke-width="{width}" fill="none"{d}/>'
    if arrow:
        if y1 == y2:
            s = 1 if x2 > x1 else -1
            out += f'<path d="M{x2} {y2} L{x2 - 7 * s} {y2 - 4} L{x2 - 7 * s} {y2 + 4} Z" fill="{stroke}"/>'
        else:
            s = 1 if y2 > y1 else -1
            out += f'<path d="M{x2} {y2} L{x2 - 4} {y2 - 7 * s} L{x2 + 4} {y2 - 7 * s} Z" fill="{stroke}"/>'
    return out


def box(x, y, w, h, title, lines=(), accent=None, fill="#FFFFFF"):
    """A plain rectangle with a title and small print."""
    out = [f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{fill}" stroke="{RULE}" stroke-width="1"/>']
    if accent:
        out.append(f'<rect x="{x}" y="{y}" width="3" height="{h}" fill="{accent}"/>')
    out.append(label(x + 13, y + 19, title, size=10.5, fill=INK, weight="600", family=HEAD, spacing=0.5, upper=True))
    out.append(stack(x + 13, y + 34, lines, size=9, leading=11.5, family=MONO))
    return "".join(out)


def tag(x, y, text, fill=LOOP):
    w = 8 + len(text) * 5.6
    return (
        f'<rect x="{x}" y="{y - 10}" width="{w:.0f}" height="14" fill="none" '
        f'stroke="{fill}" stroke-width="1"/>'
        + label(x + w / 2, y, text, size=8.5, fill=fill, weight="600",
                anchor="middle", family=HEAD, spacing=0.8, upper=True)
    )


def key(x, y, entries):
    """The legend. Every figure that uses a mark explains it."""
    out = []
    for i, (mark, text) in enumerate(entries):
        yy = y + i * 15
        if mark == "work":
            out.append(f'<circle cx="{x + 7}" cy="{yy - 4}" r="6.5" fill="none" stroke="{LOOP}" stroke-width="1.6"/>')
            out.append(f'<circle cx="{x + 7}" cy="{yy - 4}" r="2.5" fill="{LOOP}"/>')
        elif mark == "rest":
            out.append(f'<circle cx="{x + 7}" cy="{yy - 4}" r="6.5" fill="none" stroke="{LOOP}" stroke-width="1.6"/>')
            out.append(f'<path d="M{x + 3.5} {yy - 4} l2.5 3 l5 -6" stroke="{LOOP}" stroke-width="1.5" fill="none"/>')
        elif mark == "stop":
            out.append(f'<circle cx="{x + 7}" cy="{yy - 4}" r="6.5" fill="none" stroke="{STOP}" stroke-width="1.6"/>')
            out.append(f'<path d="M{x + 3.5} {yy - 4} H{x + 10.5}" stroke="{STOP}" stroke-width="2"/>')
        elif mark == "read":
            out.append(hair(x, yy - 4, x + 14, yy - 4, stroke=INK, width=1.4))
        elif mark == "hint":
            out.append(hair(x, yy - 4, x + 14, yy - 4, stroke=QUIET, width=1.4, dash="3 3"))
        out.append(label(x + 22, yy, text, size=8.5, fill=QUIET))
    return "".join(out)


def note(x, y, lines, width=None, anchor="start"):
    return stack(x, y, lines, size=8.5, leading=11, fill=QUIET, anchor=anchor)


def write(name: str, markup: str) -> None:
    import pathlib

    out = pathlib.Path(__file__).parent / "src"
    out.mkdir(exist_ok=True)
    (out / f"{name}.svg").write_text(markup, encoding="utf-8")
    print(f"  {name}.svg")
