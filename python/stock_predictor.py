"""Deterministic stock forecasting CLI (JSON stdin -> JSON stdout)."""

from __future__ import annotations

import json
import math
import statistics
import sys
from datetime import date, datetime, timedelta
from typing import Any


def _parse_date(value: Any) -> date:
    return datetime.fromisoformat(str(value).replace("Z", "+00:00")).date()


def _daily_series(
    transactions: list[dict[str, Any]], today: date
) -> tuple[list[date], list[float], int]:
    totals: dict[date, float] = {}
    seen: set[str] = set()
    valid_count = 0
    for row in transactions:
        identity = str(row.get("id", ""))
        if identity and identity in seen:
            continue
        if identity:
            seen.add(identity)
        try:
            quantity = float(row.get("quantity", 0))
            day = _parse_date(row.get("date"))
        except (TypeError, ValueError):
            continue
        if quantity <= 0 or day > today:
            continue
        totals[day] = totals.get(day, 0.0) + quantity
        valid_count += 1
    if not totals:
        return [], [], 0
    start = min(totals)
    days, values = [], []
    cursor = start
    while cursor <= today:
        days.append(cursor)
        values.append(totals.get(cursor, 0.0))
        cursor += timedelta(days=1)
    return days, values, valid_count


def _stock_status(stock: int, safety: int) -> str:
    return "Mendesak" if stock < safety else ("Waspada" if stock == safety else "Aman")


def _forecast_linear_regression(series: list[float], horizon: int) -> tuple[list[float], float]:
    from sklearn.linear_model import LinearRegression  # lazy import: hanya saat histori cukup

    features = [[index] for index in range(len(series))]
    model = LinearRegression()
    model.fit(features, series)
    future = [[len(series) + index] for index in range(horizon)]
    forecast_values = [max(0.0, float(value)) for value in model.predict(future)]
    score = max(0.0, float(model.score(features, series)))
    return forecast_values, score


def _holt_winters_additive(
    series: list[float],
    horizon: int,
    season_len: int = 7,
    alpha: float = 0.35,
    beta: float = 0.05,
    gamma: float = 0.3,
) -> tuple[list[float], float, float]:
    n = len(series)
    initial_level = sum(series[:season_len]) / season_len
    if n >= season_len * 2:
        initial_trend = sum(
            (series[season_len + i] - series[i]) / season_len for i in range(season_len)
        ) / season_len
    else:
        initial_trend = 0.0

    raw_seasonals = [series[i] - initial_level for i in range(season_len)]
    mean_seasonal = sum(raw_seasonals) / season_len
    seasonals = [value - mean_seasonal for value in raw_seasonals]

    level = initial_level
    trend = initial_trend
    sse = 0.0
    residuals: list[float] = []

    for t in range(season_len, n):
        season_idx = t % season_len
        prev_season = seasonals[season_idx]
        one_step_pred = max(0.0, level + trend + prev_season)
        err = series[t] - one_step_pred
        sse += err * err
        residuals.append(series[t])

        new_level = alpha * (series[t] - prev_season) + (1.0 - alpha) * (level + trend)
        new_trend = beta * (new_level - level) + (1.0 - beta) * trend
        new_season = gamma * (series[t] - new_level) + (1.0 - gamma) * prev_season
        level = new_level
        trend = new_trend
        seasonals[season_idx] = new_season

    phi = 0.96
    forecast_values: list[float] = []
    trend_sum = 0.0
    for h in range(1, horizon + 1):
        trend_sum += phi**h
        season_idx = (n + h - 1) % season_len
        predicted = max(0.0, level + trend * trend_sum + seasonals[season_idx])
        forecast_values.append(predicted)

    if residuals:
        mean_y = sum(residuals) / len(residuals)
        sst = sum((y - mean_y) ** 2 for y in residuals)
        pseudo_r2 = max(0.0, 1.0 - (sse / sst)) if sst > 1e-9 else 0.75
    else:
        pseudo_r2 = 0.5

    return forecast_values, sse, min(1.0, pseudo_r2)


def _fit_seasonal_exponential_smoothing(
    series: list[float],
    horizon: int,
    season_len: int = 7,
) -> tuple[list[float], dict[str, float], float]:
    best_sse = float("inf")
    best_forecast: list[float] = []
    best_params: dict[str, float] = {"alpha": 0.35, "beta": 0.05, "gamma": 0.3}
    best_score = 0.5

    for alpha in (0.2, 0.35, 0.5):
        for beta in (0.02, 0.08):
            for gamma in (0.2, 0.4):
                forecast, sse, score = _holt_winters_additive(
                    series,
                    horizon,
                    season_len=season_len,
                    alpha=alpha,
                    beta=beta,
                    gamma=gamma,
                )
                if sse < best_sse:
                    best_sse = sse
                    best_forecast = forecast
                    best_params = {"alpha": alpha, "beta": beta, "gamma": gamma}
                    best_score = score

    return best_forecast, best_params, best_score


def _compute_error_metrics(actual: list[float], predicted: list[float]) -> dict[str, Any]:
    n = len(actual)
    errors = [pred - truth for truth, pred in zip(actual, predicted)]
    mae = sum(abs(err) for err in errors) / n
    rmse = math.sqrt(sum(err * err for err in errors) / n)
    actual_total = sum(actual)
    predicted_total = sum(predicted)

    if actual_total > 0:
        window_mape = abs(predicted_total - actual_total) / actual_total * 100.0
    else:
        window_mape = 0.0 if predicted_total == 0 else 100.0

    positive_pairs = [(truth, pred) for truth, pred in zip(actual, predicted) if truth > 0]
    daily_mape = (
        round(sum(abs(pred - truth) / truth for truth, pred in positive_pairs) / len(positive_pairs) * 100.0, 2)
        if positive_pairs
        else None
    )

    smape_terms = [
        2.0 * abs(pred - truth) / (abs(truth) + abs(pred))
        for truth, pred in zip(actual, predicted)
        if (abs(truth) + abs(pred)) > 0
    ]
    smape = sum(smape_terms) / len(smape_terms) * 100.0 if smape_terms else 0.0

    mape = round(window_mape, 2)
    accuracy_grade = "Tinggi" if mape <= 15.0 else ("Sedang" if mape <= 35.0 else "Rendah")

    return {
        "mape": mape,
        "window_mape": round(window_mape, 2),
        "daily_mape": daily_mape,
        "smape": round(smape, 2),
        "rmse": round(rmse, 4),
        "mae": round(mae, 4),
        "actual_total": round(actual_total, 2),
        "predicted_total": round(predicted_total, 2),
        "accuracy_grade": accuracy_grade,
    }


def _evaluate_backtesting(
    usage: list[float],
    nonzero_days: int,
    candidate_keys: list[str],
    season_len: int = 7,
) -> dict[str, Any]:
    history_days = len(usage)
    if history_days < 14 or nonzero_days < 4:
        return {
            "available": False,
            "reason": "Minimal 14 hari histori dan 4 hari transaksi OUT diperlukan untuk backtesting otomatis.",
        }

    if history_days >= 60:
        holdout_days = 30
    elif history_days >= 30:
        holdout_days = min(14, max(7, history_days // 3))
    else:
        holdout_days = max(5, history_days // 3)

    train = usage[:-holdout_days]
    actual = usage[-holdout_days:]

    if not train or sum(train) <= 0:
        return {
            "available": False,
            "reason": "Periode latih awal belum memiliki transaksi keluar untuk evaluasi backtesting.",
        }

    candidates: dict[str, dict[str, Any]] = {}
    for model_key in candidate_keys:
        if model_key == "simple_average":
            avg = sum(train) / len(train)
            preds = [avg] * holdout_days
        elif model_key == "linear_regression":
            preds, _ = _forecast_linear_regression(train, holdout_days)
            if sum(preds) <= 0:
                avg = sum(train) / len(train)
                preds = [avg] * holdout_days
        elif model_key == "seasonal_exponential_smoothing" and len(train) >= season_len * 2:
            preds, _, _ = _fit_seasonal_exponential_smoothing(train, holdout_days, season_len=season_len)
        else:
            continue

        candidates[model_key] = _compute_error_metrics(actual, preds)

    if not candidates:
        return {
            "available": False,
            "reason": "Data latih tidak mencukupi untuk mengevaluasi model kandidat.",
        }

    return {
        "available": True,
        "train_days": len(train),
        "holdout_days": holdout_days,
        "candidates": candidates,
    }


def _base_result(
    item_id: Any,
    stock: int,
    minimum: int,
    today: date,
    count: int,
    out_days: int,
    history_days: int,
    incoming_po: int = 0,
) -> dict[str, Any]:
    return {
        "barang_id": item_id,
        "current_stock": stock,
        "incoming_po_stock": incoming_po,
        "effective_stock": stock + incoming_po,
        "prediction_available": False,
        "predicted_30_day_need": None,
        "demand_30_days": None,
        "predicted_minimum_date": None,
        "predicted_depletion_date": None,
        "safety_stock": minimum,
        "recommended_restock": 0,
        "status": "Perlu Ditinjau",
        "method": "cold_start",
        "confidence": None,
        "out_transaction_count": count,
        "out_transaction_days": out_days,
        "history_days": history_days,
        "reason": "Input Cold Start belum lengkap",
        "analysis_status": "missing_input",
        "message": "Input Cold Start belum lengkap",
        "metrics": None,
        "requires_review": False,
        "anomaly_reason": None,
        "missing_inputs": [],
        "fallback_used": False,
        "analyzed_at": datetime.combine(today, datetime.min.time()).isoformat(),
    }


def predict(payload: dict[str, Any], today: date | None = None) -> dict[str, Any]:
    today = today or date.today()
    item = payload["item"]
    stock = max(0, int(item["current_stock"]))
    incoming_po = max(0, int(item.get("incoming_po_stock") or 0))
    effective_stock = stock + incoming_po
    minimum = max(0, int(item.get("minimum_stock", 5)))
    horizon = max(1, int(payload.get("forecast_days", 30)))
    minimum_history = max(1, int(payload.get("minimum_history_days", 30)))
    minimum_out_days = max(1, int(payload.get("minimum_out_transaction_days", 5)))
    days, usage, valid_count = _daily_series(payload.get("out_transactions", []), today)
    nonzero_days, history_days = sum(value > 0 for value in usage), len(days)
    result = _base_result(
        item.get("id"),
        stock,
        minimum,
        today,
        valid_count,
        nonzero_days,
        history_days,
        incoming_po,
    )
    lead_time = item.get("lead_time_days")
    lead_time = int(lead_time) if lead_time not in (None, "") else None

    model_key = "cold_start"
    smoothing_params: dict[str, float] | None = None
    seasonal_period: int | None = None
    backtesting: dict[str, Any] = {
        "available": False,
        "reason": "Backtesting memerlukan data histori transaksi OUT minimal 14 hari.",
    }

    if valid_count == 0:
        estimate = item.get("daily_usage_estimate")
        estimate = float(estimate) if estimate not in (None, "") else None
        missing = []
        if estimate is None or estimate <= 0:
            missing.append("estimasi pemakaian harian")
        if lead_time is None or lead_time <= 0:
            missing.append("lead time")
        result["missing_inputs"] = missing
        if missing:
            result["reason"] = result["message"] = (
                "Lengkapi " + " dan ".join(missing) + " untuk menghitung prediksi Cold Start."
            )
            return result
        daily_rate = estimate
        forecast_values = [daily_rate] * horizon
        method = "cold_start"
        model_key = "cold_start"
        confidence = 0.35
        reason = "Belum ada transaksi OUT; estimasi manual digunakan."
        backtesting = {
            "available": False,
            "reason": "Belum ada histori transaksi OUT untuk melakukan backtesting.",
        }
    elif history_days < minimum_history or nonzero_days < minimum_out_days:
        daily_rate = sum(usage) / history_days
        forecast_values = [daily_rate] * horizon
        method = "simple_average"
        model_key = "simple_average"
        confidence = round(
            min(0.6, 0.25 + 0.35 * min(history_days / minimum_history, 1.0)), 2
        )
        reason = (
            f"Histori {history_days} hari/{nonzero_days} hari OUT belum cukup untuk ML; "
            "rata-rata pemakaian harian digunakan."
        )
        bt_raw = _evaluate_backtesting(usage, nonzero_days, ["simple_average"])
        if bt_raw.get("available") and "simple_average" in bt_raw.get("candidates", {}):
            chosen_bt = bt_raw["candidates"]["simple_average"]
            backtesting = {
                "available": True,
                "selected_model": "simple_average",
                "train_days": bt_raw["train_days"],
                "holdout_days": bt_raw["holdout_days"],
                **chosen_bt,
                "candidates": bt_raw["candidates"],
            }
        else:
            backtesting = bt_raw
    else:
        lr_forecast, lr_score = _forecast_linear_regression(usage, horizon)
        lr_daily_rate = sum(lr_forecast) / horizon

        can_try_seasonal = history_days >= 28 and nonzero_days >= 14
        candidate_keys = ["linear_regression"]
        if can_try_seasonal:
            candidate_keys.append("seasonal_exponential_smoothing")

        bt_raw = _evaluate_backtesting(usage, nonzero_days, candidate_keys, season_len=7)
        candidates = bt_raw.get("candidates", {}) if bt_raw.get("available") else {}

        use_seasonal = False
        seasonal_forecast: list[float] = []
        seasonal_params: dict[str, float] = {}
        seasonal_score = 0.0

        if can_try_seasonal and "seasonal_exponential_smoothing" in candidates and "linear_regression" in candidates:
            lr_rmse = candidates["linear_regression"]["rmse"]
            hw_rmse = candidates["seasonal_exponential_smoothing"]["rmse"]
            if hw_rmse < lr_rmse * 0.95:
                seasonal_forecast, seasonal_params, seasonal_score = _fit_seasonal_exponential_smoothing(
                    usage, horizon, season_len=7
                )
                if sum(seasonal_forecast) / horizon > 0:
                    use_seasonal = True

        if use_seasonal:
            forecast_values = seasonal_forecast
            daily_rate = sum(forecast_values) / horizon
            confidence = round(min(0.95, 0.65 + 0.3 * seasonal_score), 2)
            method = "machine_learning"
            model_key = "seasonal_exponential_smoothing"
            seasonal_period = 7
            smoothing_params = seasonal_params
            reason = (
                "Model musiman Holt-Winters (siklus mingguan 7 hari) dipilih karena error backtesting "
                "lebih rendah dibanding regresi linear."
            )
        else:
            forecast_values = lr_forecast
            daily_rate = lr_daily_rate
            confidence = round(min(0.95, 0.65 + 0.3 * lr_score), 2)
            method = "machine_learning"
            model_key = "linear_regression"
            reason = "Regresi tren menggunakan histori OUT hingga waktu analisis."

        if bt_raw.get("available") and model_key in candidates:
            backtesting = {
                "available": True,
                "selected_model": model_key,
                "train_days": bt_raw["train_days"],
                "holdout_days": bt_raw["holdout_days"],
                **candidates[model_key],
                "candidates": candidates,
            }
        else:
            backtesting = bt_raw

    if daily_rate <= 0:
        avg_rate = sum(usage) / history_days if history_days > 0 else 0.0
        if avg_rate > 0:
            forecast_values = [avg_rate] * horizon
            daily_rate = avg_rate
            confidence = max(0.3, round(confidence * 0.7, 2)) if confidence is not None else 0.3
            reason = "Regresi tren linear menukik ke nol; disesuaikan dengan rata-rata konsumsi historis."
        else:
            result["reason"] = result["message"] = "Permintaan harian bernilai nol"
            return result

    demand = sum(forecast_values)
    safety = max(minimum, int(math.ceil(daily_rate * (lead_time or 7))))
    restock = max(int(math.ceil(demand + safety - effective_stock)), 0)
    if incoming_po > 0:
        reason = f"{reason} Memperhitungkan {incoming_po} unit PO terbuka dalam pengiriman."
    minimum_date = (
        today + timedelta(days=max(0, math.ceil((stock - safety) / daily_rate)))
        if stock > safety
        else None
    )
    depletion_date = today + timedelta(days=max(0, math.ceil(stock / daily_rate)))
    positive = [value for value in usage if value > 0]
    median = statistics.median(positive) if positive else 0
    outlier = bool(median and max(positive) > median * 5)
    extreme = restock > max(effective_stock * 5, minimum * 10, 100)

    metrics_payload: dict[str, Any] = {
        "daily_demand": round(daily_rate, 4),
        "calendar_days": history_days,
        "model": model_key,
        "backtesting": backtesting,
    }
    if seasonal_period is not None:
        metrics_payload["seasonal_period"] = seasonal_period
    if smoothing_params is not None:
        metrics_payload["smoothing_params"] = smoothing_params

    result.update(
        {
            "incoming_po_stock": incoming_po,
            "effective_stock": effective_stock,
            "prediction_available": True,
            "predicted_30_day_need": round(demand, 2),
            "demand_30_days": round(demand, 2),
            "predicted_minimum_date": (
                minimum_date.isoformat() if minimum_date else None
            ),
            "predicted_depletion_date": depletion_date.isoformat(),
            "safety_stock": safety,
            "recommended_restock": restock,
            "status": (
                "Perlu Ditinjau"
                if outlier or extreme
                else (
                    "Mendesak"
                    if stock < safety and (incoming_po == 0 or restock > 0)
                    else (
                        "Waspada"
                        if stock < safety
                        else ("Perlu Restock" if restock > 0 else _stock_status(stock, safety))
                    )
                )
            ),
            "method": method,
            "confidence": confidence,
            "reason": reason,
            "analysis_status": "completed",
            "message": None,
            "metrics": metrics_payload,
            "requires_review": outlier or extreme,
            "anomaly_reason": (
                "Outlier permintaan atau rekomendasi restock ekstrem"
                if outlier or extreme
                else None
            ),
        }
    )
    return result


def main() -> int:
    try:
        payload = json.load(sys.stdin)
        output = (
            [predict(row) for row in payload]
            if isinstance(payload, list)
            else predict(payload)
        )
        print(json.dumps(output, ensure_ascii=True, allow_nan=False))
        return 0
    except Exception as exc:
        print(json.dumps({"error": str(exc)}, ensure_ascii=True), file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
