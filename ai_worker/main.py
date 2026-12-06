import json
import logging
import os
import sys
import time
from datetime import datetime

import pandas as pd
import pika
import redis
from sqlalchemy import create_engine, text
from sqlalchemy.engine import URL

from events import InvalidEvent, parse_event
from predictor import SaleRecord, StockPrediction, calculate_stock_prediction

os.makedirs('logs', exist_ok=True)

logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s [%(levelname)s] %(message)s',
    handlers=[
        logging.FileHandler("logs/worker.log"),
        logging.StreamHandler(sys.stdout)
    ]
)
logger = logging.getLogger(__name__)


def required_env(name: str) -> str:
    value = os.getenv(name)
    if not value:
        raise RuntimeError(f"Falta la variable de entorno {name}.")
    return value


logger.info("⏳ Iniciando Forecast Worker... Esperando servicios...")

redis_client = redis.Redis(
    host=os.getenv('REDIS_HOST', 'redis'),
    port=int(os.getenv('REDIS_PORT', '6379')),
    db=int(os.getenv('REDIS_DB', '0')),
)

db_url = URL.create(
    'mysql+mysqlconnector',
    username=required_env('DB_USERNAME'),
    password=required_env('DB_PASSWORD'),
    host=os.getenv('DB_HOST', 'db'),
    port=int(os.getenv('DB_PORT', '3306')),
    database=os.getenv('DB_DATABASE', 'inventory_db'),
)
db_engine = create_engine(db_url)

RABBIT_HOST = os.getenv('RABBITMQ_HOST', 'rabbitmq')
RABBIT_PORT = int(os.getenv('RABBITMQ_PORT', '5672'))
RABBIT_USER = required_env('RABBITMQ_USER')
RABBIT_PASSWORD = required_env('RABBITMQ_PASSWORD')
QUEUE_NAME = os.getenv('RABBITMQ_QUEUE', 'inventory_events')
DLX = os.getenv('RABBITMQ_DLX', 'inventory_dlx')
DLQ = os.getenv('RABBITMQ_DLQ', 'inventory_events_dlq')
DLQ_ROUTING_KEY = os.getenv('RABBITMQ_DLQ_ROUTING_KEY', 'inventory_events_dlq')


def get_db_connection():
    return db_engine.connect()


def declare_topology(channel):
    channel.exchange_declare(exchange=DLX, exchange_type='direct', durable=True)
    channel.queue_declare(queue=DLQ, durable=True)
    channel.queue_bind(queue=DLQ, exchange=DLX, routing_key=DLQ_ROUTING_KEY)
    channel.queue_declare(
        queue=QUEUE_NAME,
        durable=True,
        arguments={
            'x-dead-letter-exchange': DLX,
            'x-dead-letter-routing-key': DLQ_ROUTING_KEY,
        },
    )


def predict_stock_depletion(product_id: int) -> StockPrediction:
    logger.info(f"📊 Analizando producto ID {product_id}...")

    with get_db_connection() as conn:
        product = conn.execute(
            text("SELECT stock, name FROM products WHERE id = :pid"),
            {"pid": product_id},
        ).fetchone()

    if product is None:
        logger.warning(f"⚠️ Producto {product_id} no encontrado.")
        return StockPrediction("Producto no encontrado", None, 0.0)

    current_stock, product_name = product

    query = text("SELECT created_at, quantity FROM sales WHERE product_id = :pid ORDER BY created_at ASC")
    df = pd.read_sql(query, db_engine, params={"pid": product_id})

    sales = [
        SaleRecord(
            created_at=pd.Timestamp(row.created_at).to_pydatetime(),
            quantity=int(row.quantity),
        )
        for row in df.itertuples(index=False)
    ]

    prediction = calculate_stock_prediction(
        sales,
        current_stock=int(current_stock),
        now=datetime.now(),
    )

    logger.info(
        f"   Producto: {product_name} | Stock: {current_stock} | "
        f"Velocidad: {prediction.daily_velocity:.2f} u/día | "
        f"Confianza: {prediction.confidence}"
    )

    return prediction


def callback(ch, method, properties, body):
    try:
        event, product_id = parse_event(body)
        logger.info(f"📩 Evento recibido: {event} de producto {product_id}")

        prediction = predict_stock_depletion(product_id)
        prediction_text = prediction.text
        prediction_payload = prediction.to_dict()
        prediction_json = json.dumps(prediction_payload)

        with get_db_connection() as conn:
            update_query = text(
                "UPDATE products "
                "SET sales_prediction = :pred, sales_prediction_data = :data, "
                "prediction_updated_at = :updated "
                "WHERE id = :pid"
            )
            conn.execute(update_query, {
                "pred": prediction_text,
                "data": prediction_json,
                "updated": datetime.now(),
                "pid": product_id,
            })
            conn.commit()

        redis_key = f"product_{product_id}_prediction"
        redis_client.setex(redis_key, 86400, prediction_json)

        logger.info(f"✅ BD Actualizada con predicción: {prediction_text}")

        ch.basic_ack(delivery_tag=method.delivery_tag)

    except InvalidEvent as e:
        logger.error(f"❌ Evento inválido, enviando a DLQ: {e}")
        ch.basic_nack(delivery_tag=method.delivery_tag, requeue=False)
    except Exception:
        logger.exception("🔥 Error procesando mensaje, enviando a DLQ")
        ch.basic_nack(delivery_tag=method.delivery_tag, requeue=False)


def main():
    while True:
        try:
            connection = pika.BlockingConnection(pika.ConnectionParameters(
                host=RABBIT_HOST,
                port=RABBIT_PORT,
                credentials=pika.PlainCredentials(RABBIT_USER, RABBIT_PASSWORD),
            ))
            channel = connection.channel()
            declare_topology(channel)
            channel.basic_qos(prefetch_count=1)
            channel.basic_consume(queue=QUEUE_NAME, on_message_callback=callback)

            logger.info(' [*] Forecast Worker escuchando eventos... Logs en: logs/worker.log')
            channel.start_consuming()

        except pika.exceptions.AMQPConnectionError:
            logger.warning("⚠️ RabbitMQ no está listo, reintentando en 5 segundos...")
            time.sleep(5)
        except Exception as e:
            logger.critical(f"❌ Error fatal inesperado: {e}")
            time.sleep(5)


if __name__ == '__main__':
    main()
