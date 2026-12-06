from collections import defaultdict
from dataclasses import asdict, dataclass
from datetime import datetime, timedelta
from math import sqrt
from typing import Iterable, Optional


WINDOW_DAYS = 14


@dataclass(frozen=True)
class SaleRecord:
    created_at: datetime
    quantity: int


@dataclass(frozen=True)
class StockPrediction:
    text: str
    days_left: Optional[float]
    daily_velocity: float
    confidence: str
    method: str
    sample_days: int
    active_days: int
    calculated_at: str

    def to_dict(self) -> dict:
        return asdict(self)


def _confidence(values: list[int], active_days: int, sample_days: int) -> str:
    if sample_days < 2 or active_days <= 1:
        return "baja"

    mean = sum(values) / len(values)
    if mean <= 0:
        return "baja"

    variance = sum((value - mean) ** 2 for value in values) / len(values)
    coefficient_of_variation = sqrt(variance) / mean

    if sample_days >= 7 and active_days >= 3 and coefficient_of_variation <= 0.75:
        return "alta"

    if sample_days >= 3 and active_days >= 2:
        return "media"

    return "baja"


def calculate_stock_prediction(
    sales: Iterable[SaleRecord],
    current_stock: int,
    now: datetime,
) -> StockPrediction:
    """Predice el agotamiento usando una media móvil diaria de 14 días.

    Es una función pura para poder testearla sin MySQL, RabbitMQ ni pandas.
    """
    sales = list(sales)
    calculated_at = now.isoformat()

    if current_stock <= 0:
        return StockPrediction(
            text="⚠️ ¡CRÍTICO! Sin stock",
            days_left=0.0,
            daily_velocity=0.0,
            confidence="alta",
            method="stock",
            sample_days=0,
            active_days=0,
            calculated_at=calculated_at,
        )

    if not sales:
        return StockPrediction(
            text="Insuficientes datos",
            days_left=None,
            daily_velocity=0.0,
            confidence="baja",
            method="moving_average_14d",
            sample_days=0,
            active_days=0,
            calculated_at=calculated_at,
        )

    today = now.date()
    first_sale_date = min(sale.created_at.date() for sale in sales)
    window_start = max(first_sale_date, today - timedelta(days=WINDOW_DAYS - 1))
    sample_days = (today - window_start).days + 1

    daily_totals = defaultdict(int)

    for sale in sales:
        sale_date = sale.created_at.date()
        if window_start <= sale_date <= today:
            daily_totals[sale_date] += sale.quantity

    values = [
        daily_totals.get(window_start + timedelta(days=offset), 0)
        for offset in range(sample_days)
    ]

    total_sold = sum(values)
    active_days = sum(1 for value in values if value > 0)

    if total_sold <= 0:
        return StockPrediction(
            text="Ventas detenidas",
            days_left=None,
            daily_velocity=0.0,
            confidence="baja",
            method="moving_average_14d",
            sample_days=sample_days,
            active_days=0,
            calculated_at=calculated_at,
        )

    daily_velocity = total_sold / sample_days
    days_left = current_stock / daily_velocity
    confidence = _confidence(values, active_days, sample_days)

    if days_left < 1:
        text = "⚠️ ¡CRÍTICO! Se agota hoy"
    else:
        text = f"Se agota en {days_left:.1f} días"

    return StockPrediction(
        text=text,
        days_left=days_left,
        daily_velocity=daily_velocity,
        confidence=confidence,
        method="moving_average_14d",
        sample_days=sample_days,
        active_days=active_days,
        calculated_at=calculated_at,
    )
