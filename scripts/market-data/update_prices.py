
import argparse
import json
import logging
from pathlib import Path

import yfinance as yf


logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s - %(levelname)s - %(message)s"
)


def download_prices(assets):
    results = []

    for asset in assets:
        asset_id = asset["id"]
        symbol = asset["symbol"]

        try:
            logging.info("Downloading %s", symbol)

            ticker = yf.Ticker(symbol)

            # Pobieramy ostatnie 7 dni zamiast całej historii.
            # Kilka dni zapasu pozwala uzupełnić brakujące notowania.
            history = ticker.history(
                period="7d",
                interval="1d",
                auto_adjust=False,
                actions=False
            )

            if history.empty:
                logging.warning("No data for %s", symbol)
                continue

            for date, row in history.iterrows():
                results.append({
                    "asset_id": asset_id,
                    "date": date.strftime("%Y-%m-%d"),
                    "open": float(row["Open"]),
                    "high": float(row["High"]),
                    "low": float(row["Low"]),
                    "close": float(row["Close"]),
                    "volume": int(row["Volume"])
                    if row["Volume"] == row["Volume"] else None
                })

        except Exception:
            logging.exception("Failed to download %s", symbol)

    return results


def main():
    parser = argparse.ArgumentParser()

    parser.add_argument("--input", required=True)
    parser.add_argument("--output", required=True)

    args = parser.parse_args()

    input_path = Path(args.input)
    output_path = Path(args.output)

    with input_path.open("r", encoding="utf-8") as file:
        assets = json.load(file)

    prices = download_prices(assets)

    output = {
        "prices": prices
    }

    output_path.parent.mkdir(parents=True, exist_ok=True)

    with output_path.open("w", encoding="utf-8") as file:
        json.dump(output, file, ensure_ascii=False)

    logging.info("Downloaded %s price records.", len(prices))


if __name__ == "__main__":
    main()
