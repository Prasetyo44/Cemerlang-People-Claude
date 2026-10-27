"""Penghubung mesin absensi Cemerlang People. Hanya membaca log; tidak pernah mengubah pengguna, jam, atau log di mesin."""
import argparse
import datetime as dt
import hashlib
import ipaddress
import json
import logging
from logging.handlers import RotatingFileHandler
import os
from pathlib import Path
import sqlite3
import time
import urllib.error
import urllib.request
from urllib.parse import urlparse

WIB = dt.timezone(dt.timedelta(hours=7))
API_PATH = '/api/v1/machine/logs'

def load_config(path):
    config = json.loads(Path(path).read_text(encoding='utf-8-sig'))
    url = urlparse(config.get('api_url', ''))
    if url.scheme != 'https' or not url.hostname or url.path != API_PATH or url.query or url.fragment or url.username or url.port not in (None, 443):
        raise ValueError('Alamat API harus HTTPS dan berakhir dengan %s. Unduh ulang config.json dari HRIS.' % API_PATH)
    token = config.get('api_token', '')
    if len(token) != 48 or not token.isascii() or not token.isalnum():
        raise ValueError('Kunci penghubung belum valid. Unduh config.json dari HRIS.')
    address = ipaddress.ip_address(config['device_ip'])
    if address.version != 4 or not address.is_private or address.is_loopback:
        raise ValueError('Gunakan alamat IPv4 LAN mesin kantor.')
    if not 1 <= int(config.get('device_port', 4370)) <= 65535:
        raise ValueError('Port tidak valid.')
    dt.date.fromisoformat(config['start_date'])
    if not config.get('expected_serial'):
        raise ValueError('Nomor seri wajib diisi.')
    if config.get('transport', 'tcp') not in ('tcp', 'udp'):
        raise ValueError('Transport harus tcp atau udp.')
    return config

def open_queue(path):
    db = sqlite3.connect(path)
    db.execute('PRAGMA journal_mode=WAL')
    db.execute('CREATE TABLE IF NOT EXISTS queue (id TEXT PRIMARY KEY, payload TEXT, sent_at INTEGER)')
    db.commit()
    return db

def normalize_event(event):
    timestamp = event.timestamp
    if not isinstance(timestamp, dt.datetime):
        raise ValueError('Format waktu mesin tidak didukung.')
    timestamp = timestamp.replace(tzinfo=WIB) if timestamp.tzinfo is None else timestamp.astimezone(WIB)
    return {'userId': str(event.user_id), 'timestamp': timestamp.isoformat(timespec='seconds'),
            'punch': int(event.punch), 'verification': int(event.status)}

def enqueue(db, serial, events, start_date):
    count = 0
    for event in events:
        item = normalize_event(event)
        if item['timestamp'][:10] < start_date:
            continue
        payload = json.dumps(item, sort_keys=True, separators=(',', ':'))
        identity = hashlib.sha256((serial + '|' + payload).encode()).hexdigest()
        count += db.execute('INSERT OR IGNORE INTO queue(id,payload) VALUES(?,?)', (identity, payload)).rowcount
    db.commit()
    return count

def collect(config):
    from zk import ZK
    connection = None
    try:
        device = ZK(config['device_ip'], port=int(config.get('device_port', 4370)), timeout=60,
                    password=int(config.get('device_password', 0)), force_udp=config.get('transport') == 'udp',
                    ommit_ping=True, verbose=False)
        connection = device.connect()
        serial = str(connection.get_serialnumber()).strip('\x00 \r\n')
        if serial != config['expected_serial']:
            raise ValueError('Nomor seri berbeda. Hentikan dan periksa konfigurasi mesin.')
        clock = connection.get_time().replace(tzinfo=WIB)
        if abs((clock - dt.datetime.now(WIB)).total_seconds()) > 300:
            raise ValueError('Jam mesin berbeda lebih dari 5 menit. Periksa jam mesin dan komputer kantor.')
        records = connection.get_attendance()
        return records
    finally:
        if connection:
            connection.disconnect()

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        raise ValueError('Pengalihan alamat API ditolak. Periksa alamat HRIS.')

def send_batch(config, events):
    payload = json.dumps({'serial': config['expected_serial'], 'events': events}).encode()
    request = urllib.request.Request(config['api_url'], payload, headers={
        'Content-Type': 'application/json', 'Authorization': 'Bearer ' + config['api_token'],
        'User-Agent': 'Cemerlang-People-Bridge/2.0', 'Accept': 'application/json'})
    try:
        with urllib.request.build_opener(NoRedirect).open(request, timeout=45) as result:
            reply = json.load(result)
    except urllib.error.HTTPError as error:
        # Do not include headers/token or personal attendance data in the log.
        raise RuntimeError('HRIS menolak kiriman (HTTP %s). Untuk 401 periksa nomor seri, kunci, atau status aktif mesin; 422 format data mesin.' % error.code) from None
    if reply.get('accepted') != len(events):
        raise RuntimeError('Jumlah log yang diakui HRIS tidak cocok. Antrean tetap disimpan.')
    if reply.get('unmapped'):
        logging.warning('%d log belum punya karyawan. Isi "ID di mesin absensi" pada data karyawan di HRIS.', reply['unmapped'])
    return reply

def flush(db, config, sender=send_batch):
    sent = 0
    for _ in range(20):
        batch = db.execute('SELECT id,payload FROM queue WHERE sent_at IS NULL ORDER BY rowid LIMIT 50').fetchall()
        if not batch:
            if not sent:
                sender(config, [])  # Tanda program masih hidup; HRIS memperbarui 'Kiriman terakhir'.
            break
        sender(config, [json.loads(row[1]) for row in batch])
        db.executemany('UPDATE queue SET sent_at=? WHERE id=?', [(int(time.time()), row[0]) for row in batch])
        db.commit()
        sent += len(batch)
    # Preserve deduplication hashes, remove older successfully delivered local payloads.
    db.execute('UPDATE queue SET payload=NULL WHERE sent_at IS NOT NULL AND sent_at<?', (int(time.time()) - 7*86400,))
    db.commit()
    return sent

def single_instance(path):
    handle = open(path, 'a+b')
    handle.seek(0)
    if os.name == 'nt':
        import msvcrt
        if os.path.getsize(path) == 0:
            handle.write(b'0'); handle.flush(); handle.seek(0)
        msvcrt.locking(handle.fileno(), msvcrt.LK_NBLCK, 1)
    else:
        import fcntl
        fcntl.flock(handle, fcntl.LOCK_EX | fcntl.LOCK_NB)
    return handle

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--config', default=str(Path(__file__).with_name('config.json')))
    parser.add_argument('--once', action='store_true')
    parser.add_argument('--check', action='store_true', help='Read machine only; do not send logs to HRIS.')
    args = parser.parse_args()
    root = Path(args.config).resolve().parent
    logging.basicConfig(level=logging.INFO, format='%(asctime)s %(levelname)s %(message)s',
                        handlers=[RotatingFileHandler(root/'bridge.log', maxBytes=512000, backupCount=3, encoding='utf-8')])
    config = load_config(args.config)
    with single_instance(root/'bridge.lock'):
        db = open_queue(root/'queue.sqlite3')
        while True:
            ok = True
            try:
                config = load_config(args.config)
                records = collect(config)
                if args.check:
                    print('Terhubung. Nomor seri sesuai. %d log dapat dibaca; belum dikirim ke HRIS.' % len(records))
                    return 0
                new = enqueue(db, config['expected_serial'], records, config['start_date'])
                logging.info('Pembacaan mesin selesai: %d log baru masuk antrean.', new)
            except Exception as error:
                ok = False
                logging.error('Pembacaan mesin gagal (%s): %s', type(error).__name__, str(error))
                if args.check:
                    print('Belum terhubung. Periksa bridge.log, kabel LAN, nomor seri, dan kunci komunikasi mesin.')
                    return 1
            try:
                if not args.check:
                    sent = flush(db, config)
                    logging.info('Sinkronisasi selesai: %d log diakui HRIS.', sent)
            except Exception as error:
                ok = False
                logging.error('Sinkronisasi tertunda (%s): %s', type(error).__name__, str(error))
            if args.once:
                return 0 if ok else 1
            time.sleep(max(60, min(3600, int(config.get('interval_seconds', 180)))))

if __name__ == '__main__':
    raise SystemExit(main())
