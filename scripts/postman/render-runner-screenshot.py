"""Render a clean Postman Collection Runner summary screenshot from JSON run output."""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path
from typing import Any

from PIL import Image, ImageDraw, ImageFont

WIDTH = 1600
SIDE_PAD = 28
INNER_W = WIDTH - SIDE_PAD * 2

BG_PAGE = "#F1F5F9"
BG_CARD = "#FFFFFF"
BG_KPI = "#F8FAFC"
BG_TOPBAR = "#1E242B"
BORDER = "#CBD5E1"
BORDER_LIGHT = "#E2E8F0"
TEXT_DARK = "#0F172A"
TEXT_BODY = "#334155"
TEXT_MUTED = "#64748B"

STATUS_CODES = {
    200: "200 OK",
    201: "201 Created",
    202: "202 Accepted",
    204: "204 No Content",
    400: "400 Bad Request",
    401: "401 Unauthorized",
    403: "403 Forbidden",
    404: "404 Not Found",
    409: "409 Conflict",
    422: "422 Unprocessable Content",
    429: "429 Too Many Requests",
}

METHOD_STYLES = {
    "GET": ("#DCFCE7", "#15803D"),
    "POST": ("#FEF3C7", "#B45309"),
    "PUT": ("#DBEAFE", "#1D4ED8"),
    "PATCH": ("#EDE9FE", "#6D28D9"),
    "DELETE": ("#FEE2E2", "#B91C1C"),
}


def load_font(candidates: list[str], size: int) -> ImageFont.FreeTypeFont | ImageFont.ImageFont:
    for path in candidates:
        if Path(path).is_file():
            return ImageFont.truetype(path, size)
    return ImageFont.load_default()


def format_bytes(num_bytes: int) -> str:
    if num_bytes >= 1024:
        return f"{num_bytes / 1024:.2f} KB"
    return f"{num_bytes} B"


def text_width(draw: ImageDraw.ImageDraw, text: str, font: Any) -> int:
    bbox = draw.textbbox((0, 0), text, font=font)
    return int(bbox[2] - bbox[0])


def truncate_to_width(draw: ImageDraw.ImageDraw, text: str, font: Any, max_w: int) -> str:
    if text_width(draw, text, font) <= max_w:
        return text
    ellipsis = "..."
    lo, hi = 0, len(text)
    while lo < hi:
        mid = (lo + hi + 1) // 2
        if text_width(draw, text[:mid] + ellipsis, font) <= max_w:
            lo = mid
        else:
            hi = mid - 1
    return text[:lo] + ellipsis


def wrap_test_badges(
    draw: ImageDraw.ImageDraw,
    tests: list[dict[str, Any]],
    badge_font: Any,
    label_font: Any,
    max_w: int,
) -> list[list[dict[str, Any]]]:
    lines: list[list[dict[str, Any]]] = [[]]
    cur_x = 0

    for item in tests:
        badge_text = "PASS" if item.get("passed") else "FAIL"
        label_text = str(item.get("name", ""))
        badge_w = text_width(draw, badge_text, badge_font) + 14
        label_w = text_width(draw, label_text, label_font)
        item_w = badge_w + 8 + label_w + 18

        if lines[-1] and cur_x + item_w > max_w:
            lines.append([])
            cur_x = 0

        lines[-1].append(
            {
                "passed": bool(item.get("passed")),
                "badge_text": badge_text,
                "label_text": label_text,
                "badge_w": badge_w,
                "total_w": item_w,
            }
        )
        cur_x += item_w

    return [line for line in lines if line]


def render_screenshot(summary: dict[str, Any], output_path: Path) -> None:
    regular_candidates = [
        r"C:\Windows\Fonts\segoeui.ttf",
        r"C:\Windows\Fonts\arial.ttf",
        "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
    ]
    bold_candidates = [
        r"C:\Windows\Fonts\segoeuib.ttf",
        r"C:\Windows\Fonts\arialbd.ttf",
        "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
    ]
    mono_candidates = [
        r"C:\Windows\Fonts\consola.ttf",
        "/usr/share/fonts/truetype/dejavu/DejaVuSansMono.ttf",
    ]

    f_title = load_font(bold_candidates, 24)
    f_brand = load_font(bold_candidates, 15)
    f_sub = load_font(regular_candidates, 13)
    f_kpi_lbl = load_font(bold_candidates, 11)
    f_kpi_val = load_font(bold_candidates, 15)
    f_tab = load_font(bold_candidates, 13)
    f_method = load_font(bold_candidates, 12)
    f_folder = load_font(regular_candidates, 13)
    f_req = load_font(bold_candidates, 13)
    f_url = load_font(mono_candidates, 12)
    f_status = load_font(bold_candidates, 12)
    f_badge = load_font(bold_candidates, 11)
    f_test = load_font(regular_candidates, 12)

    scratch_img = Image.new("RGB", (WIDTH, 100), BG_PAGE)
    scratch_draw = ImageDraw.Draw(scratch_img)

    results: list[dict[str, Any]] = list(summary.get("results", []))
    row_layouts: list[dict[str, Any]] = []
    badge_area_max_w = INNER_W - 108

    for row in results:
        wrapped = wrap_test_badges(
            scratch_draw,
            list(row.get("tests", [])),
            f_badge,
            f_test,
            badge_area_max_w,
        )
        row_h = 42 + max(1, len(wrapped)) * 24 + 12
        row_layouts.append({"row": row, "wrapped": wrapped, "height": row_h})

    topbar_h = 54
    summary_card_h = 152
    tabs_h = 46
    list_h = sum(item["height"] for item in row_layouts)
    total_h = topbar_h + 22 + summary_card_h + 14 + tabs_h + 10 + list_h + 28

    img = Image.new("RGB", (WIDTH, total_h), BG_PAGE)
    draw = ImageDraw.Draw(img)

    # Top bar
    draw.rectangle([0, 0, WIDTH, topbar_h], fill=BG_TOPBAR)
    draw.rounded_rectangle([SIDE_PAD, 14, SIDE_PAD + 34, 40], radius=6, fill="#FF6C37")
    draw.text((SIDE_PAD + 7, 19), "PM", font=f_badge, fill="#FFFFFF")
    draw.text((SIDE_PAD + 44, 17), "Postman Collection Runner  —  LogistikKu API v1 Full Parity", font=f_brand, fill="#F8FAFC")

    env_text = "Env: LogistikKu API v1 — Local Environment"
    env_w = text_width(draw, env_text, f_sub) + 24
    env_x1 = WIDTH - SIDE_PAD
    env_x0 = env_x1 - env_w
    draw.rounded_rectangle([env_x0, 13, env_x1, 41], radius=6, fill="#0F172A", outline="#334155")
    draw.text((env_x0 + 12, 18), env_text, font=f_sub, fill="#38BDF8")

    # Summary card
    y = topbar_h + 22
    draw.rounded_rectangle(
        [SIDE_PAD, y, WIDTH - SIDE_PAD, y + summary_card_h],
        radius=10,
        fill=BG_CARD,
        outline=BORDER_LIGHT,
    )
    draw.text((SIDE_PAD + 22, y + 16), "LogistikKu RESTful API v1 — Full 24-Route & OWASP Run Results", font=f_title, fill=TEXT_DARK)
    sub_text = (
        f"Ran {summary.get('ranAtWib', '')}  •  Source: Collection Runner "
        f"(docs/postman/LogistikKu_API_v1.postman_collection.json)  •  Host: {summary.get('baseUrl', '')}"
    )
    draw.text((SIDE_PAD + 22, y + 50), sub_text, font=f_sub, fill=TEXT_MUTED)

    kpis = [
        ("ITERATIONS", "1 / 1", TEXT_DARK),
        ("REQUESTS", f"{summary['totalRequests']} / {summary['totalRequests']} Executed", "#0284C7"),
        ("PASSED TESTS", f"{summary['passedTests']} / {summary['totalTests']} ({summary['passRate']}%)", "#16A34A"),
        ("FAILED", f"{summary['failedTests']} Failed", TEXT_DARK if summary["failedTests"] == 0 else "#DC2626"),
        ("DURATION", f"{summary['totalDurationMs']} ms", TEXT_DARK),
        ("AVG RESP TIME", f"{summary['avgDurationMs']} ms", TEXT_DARK),
    ]
    kpi_gap = 12
    kpi_area_w = INNER_W - 44
    kpi_w = (kpi_area_w - kpi_gap * (len(kpis) - 1)) // len(kpis)
    kpi_y = y + 82

    for idx, (lbl, val, val_color) in enumerate(kpis):
        kx0 = SIDE_PAD + 22 + idx * (kpi_w + kpi_gap)
        kx1 = kx0 + kpi_w
        draw.rounded_rectangle([kx0, kpi_y, kx1, kpi_y + 48], radius=8, fill=BG_KPI, outline=BORDER_LIGHT)
        draw.text((kx0 + 12, kpi_y + 8), lbl, font=f_kpi_lbl, fill=TEXT_MUTED)
        draw.text((kx0 + 12, kpi_y + 24), val, font=f_kpi_val, fill=val_color)

    # Tabs strip
    y += summary_card_h + 14
    passed_pill_w = text_width(draw, f"Passed ({summary['passedTests']})", f_tab) + 26
    draw.rounded_rectangle([SIDE_PAD, y + 6, SIDE_PAD + passed_pill_w, y + 34], radius=6, fill="#16A34A")
    draw.text((SIDE_PAD + 13, y + 11), f"Passed ({summary['passedTests']})", font=f_tab, fill="#FFFFFF")
    draw.text((SIDE_PAD + passed_pill_w + 18, y + 11), f"Failed ({summary['failedTests']})", font=f_tab, fill="#475569")
    draw.text((SIDE_PAD + passed_pill_w + 95, y + 11), f"All Tests ({summary['totalTests']})", font=f_tab, fill="#475569")

    legend = "HTTP Status  •  Response Time  •  Payload Size"
    draw.text((WIDTH - SIDE_PAD - text_width(draw, legend, f_sub), y + 12), legend, font=f_sub, fill=TEXT_MUTED)
    draw.line([SIDE_PAD, y + tabs_h - 2, WIDTH - SIDE_PAD, y + tabs_h - 2], fill=BORDER, width=1)

    # Request rows list
    y += tabs_h + 10
    draw.rounded_rectangle([SIDE_PAD, y, WIDTH - SIDE_PAD, y + list_h], radius=10, fill=BG_CARD, outline=BORDER_LIGHT)

    cur_y = y
    for idx, item in enumerate(row_layouts):
        row = item["row"]
        row_h = item["height"]
        if idx > 0:
            draw.line([SIDE_PAD, cur_y, WIDTH - SIDE_PAD, cur_y], fill=BORDER_LIGHT, width=1)

        method = str(row.get("method", "GET")).upper()
        m_bg, m_fg = METHOD_STYLES.get(method, ("#E2E8F0", "#334155"))
        badge_x0 = SIDE_PAD + 18
        draw.rounded_rectangle([badge_x0, cur_y + 11, badge_x0 + 58, cur_y + 33], radius=4, fill=m_bg)
        mw = text_width(draw, method, f_method)
        draw.text((badge_x0 + (58 - mw) // 2, cur_y + 14), method, font=f_method, fill=m_fg)

        code = int(row.get("status", 0))
        status_label = f"{STATUS_CODES.get(code, str(code))}  •  {row['durationMs']} ms  •  {format_bytes(int(row['payloadBytes']))}"
        st_w = text_width(draw, status_label, f_status) + 18
        st_x1 = WIDTH - SIDE_PAD - 18
        st_x0 = st_x1 - st_w
        is_2xx = 200 <= code < 300
        st_bg = "#DCFCE7" if is_2xx else "#FEF2F2"
        st_fg = "#15803D" if is_2xx else "#B91C1C"
        st_outline = "#BBF7D0" if is_2xx else "#FECACA"
        draw.rounded_rectangle([st_x0, cur_y + 10, st_x1, cur_y + 34], radius=5, fill=st_bg, outline=st_outline)
        draw.text((st_x0 + 9, cur_y + 14), status_label, font=f_status, fill=st_fg)

        url_max_w = 430
        url_text = truncate_to_width(draw, str(row.get("url", "")), f_url, url_max_w)
        url_w = text_width(draw, url_text, f_url)
        url_x = st_x0 - 14 - url_w
        draw.text((url_x, cur_y + 15), url_text, font=f_url, fill=TEXT_MUTED)

        title_x = badge_x0 + 70
        title_max_x = url_x - 16
        folder_text = f"{row.get('folder', '')}  ›  "
        folder_w = text_width(draw, folder_text, f_folder)
        draw.text((title_x, cur_y + 14), folder_text, font=f_folder, fill=TEXT_BODY)
        req_name = truncate_to_width(draw, str(row.get("name", "")), f_req, max(120, title_max_x - title_x - folder_w))
        draw.text((title_x + folder_w, cur_y + 14), req_name, font=f_req, fill=TEXT_DARK)

        test_y = cur_y + 42
        for line in item["wrapped"]:
            tx = title_x
            for t in line:
                t_bg = "#16A34A" if t["passed"] else "#DC2626"
                draw.rounded_rectangle([tx, test_y, tx + t["badge_w"], test_y + 18], radius=4, fill=t_bg)
                draw.text((tx + 7, test_y + 2), t["badge_text"], font=f_badge, fill="#FFFFFF")
                draw.text((tx + t["badge_w"] + 7, test_y + 1), t["label_text"], font=f_test, fill=TEXT_BODY)
                tx += t["total_w"]
            test_y += 24

        cur_y += row_h

    output_path.parent.mkdir(parents=True, exist_ok=True)
    img.save(output_path, format="PNG", optimize=True)


def main() -> int:
    parser = argparse.ArgumentParser(description="Render Postman runner summary JSON into PNG screenshot.")
    parser.add_argument("--input", type=Path, help="Path to summary JSON file (reads stdin if omitted).")
    parser.add_argument("--output", type=Path, required=True, help="Output PNG path.")
    args = parser.parse_args()

    raw = args.input.read_text(encoding="utf-8") if args.input else sys.stdin.read()
    summary = json.loads(raw)
    render_screenshot(summary, args.output)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
