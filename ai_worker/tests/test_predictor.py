import unittest
from datetime import datetime, timedelta

from predictor import SaleRecord, calculate_stock_prediction


NOW = datetime(2026, 1, 10, 12, 0, 0)


class CalculateStockPredictionTest(unittest.TestCase):
    def test_returns_insufficient_data_without_sales(self):
        prediction = calculate_stock_prediction([], current_stock=50, now=NOW)

        self.assertEqual(prediction.text, "Insuficientes datos")
        self.assertIsNone(prediction.days_left)
        self.assertEqual(prediction.daily_velocity, 0.0)
        self.assertEqual(prediction.confidence, "baja")
        self.assertEqual(prediction.method, "moving_average_14d")

    def test_uses_daily_average_for_recent_sales(self):
        # 5 unidades hoy: 5 u/día. Con 45 en stock quedan 9 días.
        sales = [SaleRecord(created_at=NOW - timedelta(hours=1), quantity=5)]

        prediction = calculate_stock_prediction(sales, current_stock=45, now=NOW)

        self.assertAlmostEqual(prediction.daily_velocity, 5.0)
        self.assertAlmostEqual(prediction.days_left, 9.0)
        self.assertEqual(prediction.text, "Se agota en 9.0 días")
        self.assertEqual(prediction.sample_days, 1)
        self.assertEqual(prediction.active_days, 1)
        self.assertEqual(prediction.confidence, "baja")

    def test_uses_the_days_elapsed_when_first_sale_is_older(self):
        # 10 unidades hace 2 días: 10 / 3 días muestreados = 3.33 u/día.
        sales = [SaleRecord(created_at=NOW - timedelta(hours=48), quantity=10)]

        prediction = calculate_stock_prediction(sales, current_stock=20, now=NOW)

        self.assertAlmostEqual(prediction.daily_velocity, 10 / 3)
        self.assertAlmostEqual(prediction.days_left, 6.0)
        self.assertEqual(prediction.text, "Se agota en 6.0 días")
        self.assertEqual(prediction.sample_days, 3)

    def test_marks_critical_when_less_than_one_day_left(self):
        sales = [SaleRecord(created_at=NOW - timedelta(hours=1), quantity=100)]

        prediction = calculate_stock_prediction(sales, current_stock=50, now=NOW)

        self.assertAlmostEqual(prediction.days_left, 0.5)
        self.assertEqual(prediction.text, "⚠️ ¡CRÍTICO! Se agota hoy")

    def test_marks_out_of_stock_even_without_sales(self):
        prediction = calculate_stock_prediction([], current_stock=0, now=NOW)

        self.assertEqual(prediction.text, "⚠️ ¡CRÍTICO! Sin stock")
        self.assertEqual(prediction.days_left, 0.0)
        self.assertEqual(prediction.method, "stock")

    def test_marks_stopped_sales_when_there_are_no_recent_sales(self):
        sales = [SaleRecord(created_at=NOW - timedelta(days=20), quantity=10)]

        prediction = calculate_stock_prediction(sales, current_stock=10, now=NOW)

        self.assertEqual(prediction.text, "Ventas detenidas")
        self.assertIsNone(prediction.days_left)
        self.assertEqual(prediction.sample_days, 14)
        self.assertEqual(prediction.active_days, 0)

    def test_reports_high_confidence_with_enough_history(self):
        sales = [
            SaleRecord(created_at=NOW - timedelta(days=offset), quantity=5)
            for offset in range(7)
        ]

        prediction = calculate_stock_prediction(sales, current_stock=35, now=NOW)

        self.assertEqual(prediction.confidence, "alta")
        self.assertEqual(prediction.sample_days, 7)
        self.assertEqual(prediction.active_days, 7)
        self.assertAlmostEqual(prediction.days_left, 7.0)

    def test_serializes_to_a_plain_dict(self):
        prediction = calculate_stock_prediction(
            [SaleRecord(created_at=NOW - timedelta(hours=1), quantity=5)],
            current_stock=45,
            now=NOW,
        )

        payload = prediction.to_dict()

        self.assertEqual(payload["method"], "moving_average_14d")
        self.assertEqual(payload["confidence"], "baja")
        self.assertIn("calculated_at", payload)


if __name__ == "__main__":
    unittest.main()
