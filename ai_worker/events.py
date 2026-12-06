import json
from typing import Union


SUPPORTED_EVENTS = frozenset({'sale_created', 'stock_added'})


class InvalidEvent(ValueError):
    """El mensaje no cumple el contrato mínimo de eventos."""


def parse_event(raw: Union[bytes, str]) -> tuple[str, int]:
    try:
        data = json.loads(raw)
    except (json.JSONDecodeError, TypeError) as exc:
        raise InvalidEvent('El mensaje no es JSON válido.') from exc

    if not isinstance(data, dict):
        raise InvalidEvent('El evento debe ser un objeto JSON.')

    event = data.get('event')
    if event not in SUPPORTED_EVENTS:
        raise InvalidEvent(f'Evento no soportado: {event!r}.')

    product_id = data.get('product_id')
    if isinstance(product_id, bool) or not isinstance(product_id, int) or product_id <= 0:
        raise InvalidEvent('product_id debe ser un entero positivo.')

    return event, product_id
