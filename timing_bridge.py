#!/usr/bin/env python3
import argparse
import re
import socket
import time
import urllib.request
import json

try:
    import serial
except ImportError:
    serial = None

def send_event(url, payload):
    try:
        req = urllib.request.Request(
            url,
            data=json.dumps(payload).encode('utf-8'),
            headers={'Content-Type': 'application/json'}
        )
        urllib.request.urlopen(req, timeout=2)
        print(f"[OK] Отправлено: {payload}")
    except Exception as e:
        print(f"[ERR] Ошибка связи с табло: {e}")

def format_seconds_to_str(sec_float):
    mins = int(sec_float // 60)
    rem = sec_float - mins * 60
    return f"{mins:02d}:{rem:05.2f}"

def parse_timing_packet(vendor, line):
    raw = line.strip()
    if not raw:
        return None
    v = vendor.upper()

    # 1. ALGE-Timing (TdC 8001 / Timy / SwimTime): "0001 K1 00:00:24.53" или "C0" (старт)
    if v == "ALGE":
        if re.search(r'\b(C0|START|ST)\b', raw, re.I):
            return {"timing_event": "start", "vendor": "ALGE", "raw": raw}
        if re.search(r'\b(RESET|CLR)\b', raw, re.I):
            return {"timing_event": "reset", "vendor": "ALGE", "raw": raw}
        m = re.search(r'(?:K|C|L)(\d{1,2})\s+(?:(\d{1,2}):)?(\d{1,2}:\d{2}\.\d{2})', raw, re.I)
        if m:
            lane = int(m.group(1))
            t_str = m.group(3)
            return {"timing_event": "finish", "lane": lane, "time": t_str, "vendor": "ALGE", "raw": raw}

    # 2. Swiss Timing / OMEGA (ARES 21 / Quantum): "L01 00:25.14" или "ST"
    elif v == "OMEGA":
        if re.search(r'\b(ST|START|00:00\.00)\b', raw, re.I):
            return {"timing_event": "start", "vendor": "Omega", "raw": raw}
        m = re.search(r'(?:L|LN|LANE)?\s*0?(\d{1,2})[\s,;]+(\d{1,2}:\d{2}\.\d{2}|\d{1,3}\.\d{2})', raw, re.I)
        if m:
            lane = int(m.group(1))
            t_val = m.group(2)
            if ':' not in t_val:
                t_val = format_seconds_to_str(float(t_val))
            return {"timing_event": "finish", "lane": lane, "time": t_val, "vendor": "Omega", "raw": raw}

    # 3. Colorado Time Systems (System 5 / System 6): "L1 24.89" или "S"
    elif v == "COLORADO":
        if raw.upper() in ("S", "START"):
            return {"timing_event": "start", "vendor": "Colorado", "raw": raw}
        if raw.upper() in ("R", "RESET"):
            return {"timing_event": "reset", "vendor": "Colorado", "raw": raw}
        m = re.search(r'L(\d{1,2})\s+(\d{1,2}:\d{2}\.\d{2}|\d{1,3}\.\d{2})', raw, re.I)
        if m:
            lane = int(m.group(1))
            t_val = m.group(2)
            if ':' not in t_val:
                t_val = format_seconds_to_str(float(t_val))
            return {"timing_event": "finish", "lane": lane, "time": t_val, "vendor": "Colorado", "raw": raw}

    # 4. Daktronics (OmniSport 2000): "LANE 1 00:26.11"
    elif v == "DAKTRONICS":
        if "START" in raw.upper():
            return {"timing_event": "start", "vendor": "Daktronics", "raw": raw}
        m = re.search(r'(?:LANE|L)\s*(\d{1,2})\s+(\d{1,2}:\d{2}\.\d{2}|\d{1,3}\.\d{2})', raw, re.I)
        if m:
            lane = int(m.group(1))
            t_val = m.group(2)
            if ':' not in t_val:
                t_val = format_seconds_to_str(float(t_val))
            return {"timing_event": "finish", "lane": lane, "time": t_val, "vendor": "Daktronics", "raw": raw}

    # 5. Macsha (RFID / One4All): "PASS;LANE=1;TIME=00:27.40" или "1;00:27.40"
    elif v == "MACSHA":
        if "START" in raw.upper():
            return {"timing_event": "start", "vendor": "Macsha", "raw": raw}
        m = re.search(r'(?:LANE=|^)(\d{1,2})[;,](?:TIME=)?(\d{1,2}:\d{2}\.\d{2}|\d{1,3}\.\d{2})', raw, re.I)
        if m:
            lane = int(m.group(1))
            t_val = m.group(2)
            if ':' not in t_val:
                t_val = format_seconds_to_str(float(t_val))
            return {"timing_event": "finish", "lane": lane, "time": t_val, "vendor": "Macsha", "raw": raw}

    # 6. Seiko (Swim Timing): "01 0:25.88"
    elif v == "SEIKO":
        if "START" in raw.upper():
            return {"timing_event": "start", "vendor": "Seiko", "raw": raw}
        m = re.search(r'^0?(\d{1,2})\s+(\d{1,2}:\d{2}\.\d{2}|\d{1,3}\.\d{2})', raw)
        if m:
            lane = int(m.group(1))
            t_val = m.group(2)
            if ':' not in t_val:
                t_val = format_seconds_to_str(float(t_val))
            return {"timing_event": "finish", "lane": lane, "time": t_val, "vendor": "Seiko", "raw": raw}

    return None

def run_demo(vendor, api_url):
    print(f"=== Демо-симуляция хронометража {vendor} ===")
    send_event(api_url, {"timing_event": "start", "vendor": vendor, "raw": f"{vendor}_START_PULSE"})
    for lane, delay in [(3, 2.5), (4, 0.4), (2, 0.6), (5, 0.5), (1, 0.7)]:
        time.sleep(delay)
        t_str = format_seconds_to_str(24.10 + lane * 0.45)
        send_event(api_url, {
            "timing_event": "finish",
            "lane": lane,
            "time": t_str,
            "vendor": vendor,
            "raw": f"{vendor} L{lane} {t_str}"
        })

def main():
    parser = argparse.ArgumentParser(description="Шлюз хронометража (ALGE, Omega, Colorado, Daktronics, Macsha, Seiko)")
    parser.add_argument("--vendor", default="ALGE", choices=["ALGE", "Omega", "Colorado", "Daktronics", "Macsha", "Seiko"], help="Производитель системы")
    parser.add_argument("--mode", default="serial", choices=["serial", "udp", "tcp", "demo"], help="Тип подключения")
    parser.add_argument("--port", default="/dev/ttyUSB0", help="COM-порт (COM3, /dev/ttyUSB0) или сетевой порт (5000)")
    parser.add_argument("--baud", type=int, default=9600, help="Скорость COM-порта (бод)")
    parser.add_argument("--url", default="http://localhost/api.php", help="Адрес api.php табло")
    args = parser.parse_args()

    if args.mode == "demo":
        run_demo(args.vendor, args.url)
        return

    if args.mode == "udp":
        udp_port = int(args.port)
        sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
        sock.bind(("0.0.0.0", udp_port))
        print(f"Слушаем UDP порт {udp_port} для {args.vendor}...")
        while True:
            data, _ = sock.recvfrom(1024)
            line = data.decode("utf-8", errors="ignore")
            ev = parse_timing_packet(args.vendor, line)
            if ev:
                send_event(args.url, ev)

    elif args.mode == "serial":
        if serial is None:
            print("Установите библиотеку pyserial: pip install pyserial")
            return
        print(f"Подключение к {args.port} ({args.baud} бод) для {args.vendor}...")
        with serial.Serial(args.port, args.baud, timeout=1) as ser:
            while True:
                line = ser.readline().decode("utf-8", errors="ignore")
                ev = parse_timing_packet(args.vendor, line)
                if ev:
                    send_event(args.url, ev)

if __name__ == "__main__":
    main()
