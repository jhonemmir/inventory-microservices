import unittest

from events import InvalidEvent, parse_event


class ParseEventTest(unittest.TestCase):
    def test_accepts_sale_created(self):
        self.assertEqual(
            parse_event('{"event": "sale_created", "product_id": 1}'),
            ('sale_created', 1),
        )

    def test_accepts_stock_added(self):
        self.assertEqual(
            parse_event(b'{"event": "stock_added", "product_id": 2}'),
            ('stock_added', 2),
        )

    def test_rejects_invalid_json(self):
        with self.assertRaises(InvalidEvent):
            parse_event('no es json')

    def test_rejects_unknown_event(self):
        with self.assertRaises(InvalidEvent):
            parse_event('{"event": "unknown", "product_id": 1}')

    def test_rejects_invalid_product_id(self):
        for product_id in [0, -1, '1', None, True]:
            with self.subTest(product_id=product_id):
                with self.assertRaises(InvalidEvent):
                    parse_event(
                        '{"event": "sale_created", "product_id": %s}'
                        % ('true' if product_id is True else repr(product_id).replace("'", '"'))
                    )

    def test_rejects_non_object_payload(self):
        with self.assertRaises(InvalidEvent):
            parse_event('[1, 2, 3]')


if __name__ == '__main__':
    unittest.main()
