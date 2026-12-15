
import argparse
import json
import logging
import math
from pathlib import Path

import yfinance as yf


logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s - %(levelname)s - %(message)s"
)


def download_prices(assets):
    results = []
    failures = []
    successful_asset_ids = set()

    for asset in assets:
        asset_id = asset["id"]
        symbol = asset.get("symbol", "")
        yahoo_symbol = asset.get("yahoo_symbol")

        if not yahoo_symbol:
            failures.append({
                "asset_id": asset_id,
                "symbol": symbol,
                "yahoo_symbol": yahoo_symbol,
                "error": "Missing Yahoo symbol"
            })
            continue

        try:
            logging.info("Downloading %s for %s", yahoo_symbol, symbol)

            ticker = yf.Ticker(yahoo_symbol)

            # Pobieramy ostatnie 7 dni zamiast całej historii.
            # Kilka dni zapasu pozwala uzupełnić brakujące notowania.
            history = ticker.history(
                period="7d",
                interval="1d",
                auto_adjust=False,
                actions=False,
                repair=True
            )

            if history.empty:
                failures.append({
                    "asset_id": asset_id,
                    "symbol": symbol,
                    "yahoo_symbol": yahoo_symbol,
                    "error": "No data returned"
                })
                continue

            for date, row in history.iterrows():
                open_price = finite_number(row["Open"])
                low_price = finite_number(row["Low"])
                high_price = finite_number(row["High"])
                close = finite_number(row["Close"])

                if (
                    open_price is None
                    or low_price is None
                    or high_price is None
                    or close is None
                    or min(open_price, low_price, high_price, close) <= 0
                    or low_price > high_price
                    or close < low_price
                    or close > high_price
                ):
                    logging.warning("Invalid OHLC prices for %s on %s", yahoo_symbol, date)
                    continue

                results.append({
                    "asset_id": asset_id,
                    "date": date.strftime("%Y-%m-%d"),
                    "open": open_price,
                    "high": high_price,
                    "low": low_price,
                    "close": close,
                    "volume": finite_integer(row["Volume"])
                })
                successful_asset_ids.add(asset_id)

            if asset_id not in successful_asset_ids:
                failures.append({
                    "asset_id": asset_id,
                    "symbol": symbol,
                    "yahoo_symbol": yahoo_symbol,
                    "error": "No valid close prices returned"
                })

        except Exception as exception:
            logging.exception("Failed to download %s for %s", yahoo_symbol, symbol)
            failures.append({
                "asset_id": asset_id,
                "symbol": symbol,
                "yahoo_symbol": yahoo_symbol,
                "error": str(exception)
            })

    return results, failures, successful_asset_ids


def finite_number(value):
    try:
        number = float(value)
    except (TypeError, ValueError):
        return None

    return number if math.isfinite(number) else None


def finite_integer(value):
    number = finite_number(value)

    return int(number) if number is not None else None


def main():
    parser = argparse.ArgumentParser()

    parser.add_argument("--input", required=True)
    parser.add_argument("--output", required=True)

    args = parser.parse_args()

    input_path = Path(args.input)
    output_path = Path(args.output)

    with input_path.open("r", encoding="utf-8") as file:
        assets = json.load(file)

    prices, failures, successful_asset_ids = download_prices(assets)

    output = {
        "prices": prices,
        "summary": {
            "requested_assets": len(assets),
            "successful_assets": len(successful_asset_ids),
            "failed_assets": len(failures),
            "downloaded_records": len(prices)
        },
        "failures": failures
    }

    output_path.parent.mkdir(parents=True, exist_ok=True)

    with output_path.open("w", encoding="utf-8") as file:
        json.dump(output, file, ensure_ascii=False, allow_nan=False)

    logging.info("Downloaded %s price records.", len(prices))


if __name__ == "__main__":
    main()
