"""Uji cepat penghubung tanpa mesin: python -m unittest test_bridge (dari folder ini)."""
import datetime as dt
import json
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

import bridge

VALID = {
    'api_url': 'https://hr.ichiban.id/api/v1/machine/logs',
    'api_token': 'a' * 48,
    'device_ip': '192.168.2.6',
    'device_port': 4370,
    'expected_serial': 'BRM9174960808',
    'start_date': '2026-11-01',
}


def write_config(folder, **changes):
    path = Path(folder) / 'config.json'
    path.write_text(json.dumps({**VALID, **changes}), encoding='utf-8')
    return path


def scan(user_id, when):
    return SimpleNamespace(user_id=user_id, timestamp=when, punch=0, status=1)


class BridgeTest(unittest.TestCase):
    def test_valid_config_is_accepted(self):
        with tempfile.TemporaryDirectory() as folder:
            self.assertEqual('BRM9174960808', bridge.load_config(write_config(folder))['expected_serial'])

    def test_wrong_url_public_ip_or_short_key_is_rejected(self):
        with tempfile.TemporaryDirectory() as folder:
            for changes in ({'api_url': 'http://hr.ichiban.id/api/v1/machine/logs'},
                            {'api_url': 'https://hr.ichiban.id/api/lain'},
                            {'device_ip': '8.8.8.8'},
                            {'api_token': 'pendek'}):
                with self.assertRaises(ValueError):
                    bridge.load_config(write_config(folder, **changes))

    def test_queue_skips_old_scans_and_duplicates_then_sends_in_batches(self):
        with tempfile.TemporaryDirectory() as folder:
            db = bridge.open_queue(Path(folder) / 'queue.sqlite3')
            scans = [scan(5, dt.datetime(2026, 11, 3, 7, 50, minute)) for minute in range(0, 59)]
            scans.append(scan(5, dt.datetime(2026, 10, 30, 7, 50)))

            self.assertEqual(59, bridge.enqueue(db, 'BRM', scans, '2026-11-01'))
            self.assertEqual(0, bridge.enqueue(db, 'BRM', scans, '2026-11-01'))

            batches = []
            sent = bridge.flush(db, VALID, sender=lambda config, events: batches.append(events))

            self.assertEqual(59, sent)
            self.assertEqual([50, 9], [len(batch) for batch in batches])
            self.assertEqual('2026-11-03T07:50:00+07:00', batches[0][0]['timestamp'])

    def test_failed_send_keeps_the_queue(self):
        with tempfile.TemporaryDirectory() as folder:
            db = bridge.open_queue(Path(folder) / 'queue.sqlite3')
            bridge.enqueue(db, 'BRM', [scan(5, dt.datetime(2026, 11, 3, 7, 50))], '2026-11-01')

            def offline(config, events):
                raise RuntimeError('internet putus')

            with self.assertRaises(RuntimeError):
                bridge.flush(db, VALID, sender=offline)
            self.assertEqual(1, db.execute('SELECT count(*) FROM queue WHERE sent_at IS NULL').fetchone()[0])


if __name__ == '__main__':
    unittest.main()
