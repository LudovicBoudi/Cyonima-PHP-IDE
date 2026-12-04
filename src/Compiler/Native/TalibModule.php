<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Native;

/**
 * Module TA-Lib : indicateurs techniques natifs.
 *
 * Les entrées sont des `array<float>` et les sorties ne contiennent que les
 * valeurs valides : les `lookback` premières valeurs sont omises. Les
 * fonctions `ta_*_lookback()` permettent de réaligner les séries.
 */
final class TalibModule implements NativeModule
{
    public function name(): string
    {
        return 'talib';
    }

    public function functions(): array
    {
        return [
            'ta_sma' => new NativeFunction(
                'ta_sma',
                ['input' => 'array<float>', 'period' => 'int'],
                'array<float>',
            ),
            'ta_ema' => new NativeFunction(
                'ta_ema',
                ['input' => 'array<float>', 'period' => 'int'],
                'array<float>',
            ),
            'ta_rsi' => new NativeFunction(
                'ta_rsi',
                ['input' => 'array<float>', 'period' => 'int'],
                'array<float>',
            ),
            'ta_macd' => new NativeFunction(
                'ta_macd',
                [
                    'input' => 'array<float>',
                    'fast' => 'int',
                    'slow' => 'int',
                    'signal' => 'int',
                ],
                'array<float>',
            ),
            'ta_macd_signal' => new NativeFunction(
                'ta_macd_signal',
                [
                    'input' => 'array<float>',
                    'fast' => 'int',
                    'slow' => 'int',
                    'signal' => 'int',
                ],
                'array<float>',
            ),
            'ta_macd_hist' => new NativeFunction(
                'ta_macd_hist',
                [
                    'input' => 'array<float>',
                    'fast' => 'int',
                    'slow' => 'int',
                    'signal' => 'int',
                ],
                'array<float>',
            ),
            'ta_bbands_upper' => new NativeFunction(
                'ta_bbands_upper',
                ['input' => 'array<float>', 'period' => 'int', 'deviations' => 'float'],
                'array<float>',
            ),
            'ta_bbands_middle' => new NativeFunction(
                'ta_bbands_middle',
                ['input' => 'array<float>', 'period' => 'int', 'deviations' => 'float'],
                'array<float>',
            ),
            'ta_bbands_lower' => new NativeFunction(
                'ta_bbands_lower',
                ['input' => 'array<float>', 'period' => 'int', 'deviations' => 'float'],
                'array<float>',
            ),
            'ta_atr' => new NativeFunction(
                'ta_atr',
                [
                    'high' => 'array<float>',
                    'low' => 'array<float>',
                    'close' => 'array<float>',
                    'period' => 'int',
                ],
                'array<float>',
            ),
            'ta_stoch_k' => new NativeFunction(
                'ta_stoch_k',
                [
                    'high' => 'array<float>',
                    'low' => 'array<float>',
                    'close' => 'array<float>',
                    'fastK' => 'int',
                    'slowK' => 'int',
                    'slowD' => 'int',
                ],
                'array<float>',
            ),
            'ta_stoch_d' => new NativeFunction(
                'ta_stoch_d',
                [
                    'high' => 'array<float>',
                    'low' => 'array<float>',
                    'close' => 'array<float>',
                    'fastK' => 'int',
                    'slowK' => 'int',
                    'slowD' => 'int',
                ],
                'array<float>',
            ),
            'ta_obv' => new NativeFunction(
                'ta_obv',
                ['close' => 'array<float>', 'volume' => 'array<float>'],
                'array<float>',
            ),
            'ta_sma_lookback' => new NativeFunction(
                'ta_sma_lookback',
                ['period' => 'int'],
                'int',
            ),
            'ta_ema_lookback' => new NativeFunction(
                'ta_ema_lookback',
                ['period' => 'int'],
                'int',
            ),
            'ta_rsi_lookback' => new NativeFunction(
                'ta_rsi_lookback',
                ['period' => 'int'],
                'int',
            ),
            'ta_macd_lookback' => new NativeFunction(
                'ta_macd_lookback',
                ['fast' => 'int', 'slow' => 'int', 'signal' => 'int'],
                'int',
            ),
            'ta_bbands_lookback' => new NativeFunction(
                'ta_bbands_lookback',
                ['period' => 'int', 'deviations' => 'float'],
                'int',
            ),
            'ta_atr_lookback' => new NativeFunction(
                'ta_atr_lookback',
                ['period' => 'int'],
                'int',
            ),
            'ta_stoch_lookback' => new NativeFunction(
                'ta_stoch_lookback',
                ['fastK' => 'int', 'slowK' => 'int', 'slowD' => 'int'],
                'int',
            ),
            'ta_obv_lookback' => new NativeFunction('ta_obv_lookback', [], 'int'),
        ];
    }

    public function includes(): array
    {
        return ['#include <ta_libc.h>'];
    }

    public function source(): string
    {
        return <<<'C'
            static int cy_ta_ready(void)
            {
                static int ready = 0;

                if (!ready) {
                    if (TA_Initialize() != TA_SUCCESS) {
                        return 0;
                    }

                    ready = 1;
                }

                return 1;
            }

            static double *cy_ta_input(CyArray *input, int *length)
            {
                *length = 0;

                if (input == NULL) {
                    return NULL;
                }

                cy_int count = cy_array_count(input);

                if (count <= 0) {
                    return NULL;
                }

                double *values = (double *) malloc(sizeof(double) * (size_t) count);

                if (values == NULL) {
                    return NULL;
                }

                for (cy_int index = 0; index < count; index++) {
                    CyValue item = input->items[index];

                    if (item.type == CY_VALUE_FLOAT) {
                        values[index] = item.as.floating;
                    } else if (item.type == CY_VALUE_INT) {
                        values[index] = (double) item.as.integer;
                    } else {
                        values[index] = 0.0;
                    }
                }

                *length = (int) count;

                return values;
            }

            static double *cy_ta_alloc(int length)
            {
                if (length <= 0) {
                    return NULL;
                }

                return (double *) malloc(sizeof(double) * (size_t) length);
            }

            static CyArray *cy_ta_result(TA_RetCode code, double *values, int count)
            {
                CyArray *result = cy_array_new();

                if (code == TA_SUCCESS && values != NULL) {
                    for (int index = 0; index < count; index++) {
                        cy_array_push_float(result, (cy_float) values[index]);
                    }
                }

                return result;
            }

            static CyArray *cy_ta_unary(
                CyArray *input,
                int period,
                TA_RetCode (*function)(
                    int,
                    int,
                    const double[],
                    int,
                    int *,
                    int *,
                    double[]
                )
            ) {
                if (!cy_ta_ready()) {
                    return cy_array_new();
                }

                int length = 0;
                double *values = cy_ta_input(input, &length);

                if (values == NULL) {
                    return cy_array_new();
                }

                double *output = cy_ta_alloc(length);

                if (output == NULL) {
                    free(values);
                    return cy_array_new();
                }

                int begin = 0;
                int count = 0;
                TA_RetCode code = function(
                    0,
                    length - 1,
                    values,
                    period,
                    &begin,
                    &count,
                    output
                );
                CyArray *result = cy_ta_result(code, output, count);

                free(output);
                free(values);

                return result;
            }

            static CyArray *fn_ta_sma(CyArray *input, cy_int period)
            {
                return cy_ta_unary(input, (int) period, TA_SMA);
            }

            static CyArray *fn_ta_ema(CyArray *input, cy_int period)
            {
                return cy_ta_unary(input, (int) period, TA_EMA);
            }

            static CyArray *fn_ta_rsi(CyArray *input, cy_int period)
            {
                return cy_ta_unary(input, (int) period, TA_RSI);
            }

            static CyArray *cy_ta_macd_result(
                CyArray *input,
                int fast,
                int slow,
                int signal,
                int outputIndex
            ) {
                if (!cy_ta_ready()) {
                    return cy_array_new();
                }

                int length = 0;
                double *values = cy_ta_input(input, &length);

                if (values == NULL) {
                    return cy_array_new();
                }

                double *macd = cy_ta_alloc(length);
                double *signalLine = cy_ta_alloc(length);
                double *histogram = cy_ta_alloc(length);

                if (macd == NULL || signalLine == NULL || histogram == NULL) {
                    free(macd);
                    free(signalLine);
                    free(histogram);
                    free(values);
                    return cy_array_new();
                }

                int begin = 0;
                int count = 0;
                TA_RetCode code = TA_MACD(
                    0,
                    length - 1,
                    values,
                    fast,
                    slow,
                    signal,
                    &begin,
                    &count,
                    macd,
                    signalLine,
                    histogram
                );

                double *selected = macd;

                if (outputIndex == 1) {
                    selected = signalLine;
                } else if (outputIndex == 2) {
                    selected = histogram;
                }

                CyArray *result = cy_ta_result(code, selected, count);

                free(macd);
                free(signalLine);
                free(histogram);
                free(values);

                return result;
            }

            static CyArray *fn_ta_macd(
                CyArray *input,
                cy_int fast,
                cy_int slow,
                cy_int signal
            ) {
                return cy_ta_macd_result(input, (int) fast, (int) slow, (int) signal, 0);
            }

            static CyArray *fn_ta_macd_signal(
                CyArray *input,
                cy_int fast,
                cy_int slow,
                cy_int signal
            ) {
                return cy_ta_macd_result(input, (int) fast, (int) slow, (int) signal, 1);
            }

            static CyArray *fn_ta_macd_hist(
                CyArray *input,
                cy_int fast,
                cy_int slow,
                cy_int signal
            ) {
                return cy_ta_macd_result(input, (int) fast, (int) slow, (int) signal, 2);
            }

            static CyArray *cy_ta_bbands_result(
                CyArray *input,
                int period,
                double deviations,
                int outputIndex
            ) {
                if (!cy_ta_ready()) {
                    return cy_array_new();
                }

                int length = 0;
                double *values = cy_ta_input(input, &length);

                if (values == NULL) {
                    return cy_array_new();
                }

                double *upper = cy_ta_alloc(length);
                double *middle = cy_ta_alloc(length);
                double *lower = cy_ta_alloc(length);

                if (upper == NULL || middle == NULL || lower == NULL) {
                    free(upper);
                    free(middle);
                    free(lower);
                    free(values);
                    return cy_array_new();
                }

                int begin = 0;
                int count = 0;
                TA_RetCode code = TA_BBANDS(
                    0,
                    length - 1,
                    values,
                    period,
                    deviations,
                    deviations,
                    TA_MAType_SMA,
                    &begin,
                    &count,
                    upper,
                    middle,
                    lower
                );

                double *selected = upper;

                if (outputIndex == 1) {
                    selected = middle;
                } else if (outputIndex == 2) {
                    selected = lower;
                }

                CyArray *result = cy_ta_result(code, selected, count);

                free(upper);
                free(middle);
                free(lower);
                free(values);

                return result;
            }

            static CyArray *fn_ta_bbands_upper(
                CyArray *input,
                cy_int period,
                cy_float deviations
            ) {
                return cy_ta_bbands_result(
                    input,
                    (int) period,
                    (double) deviations,
                    0
                );
            }

            static CyArray *fn_ta_bbands_middle(
                CyArray *input,
                cy_int period,
                cy_float deviations
            ) {
                return cy_ta_bbands_result(
                    input,
                    (int) period,
                    (double) deviations,
                    1
                );
            }

            static CyArray *fn_ta_bbands_lower(
                CyArray *input,
                cy_int period,
                cy_float deviations
            ) {
                return cy_ta_bbands_result(
                    input,
                    (int) period,
                    (double) deviations,
                    2
                );
            }

            static CyArray *fn_ta_atr(
                CyArray *high,
                CyArray *low,
                CyArray *close,
                cy_int period
            ) {
                if (!cy_ta_ready()) {
                    return cy_array_new();
                }

                int highLength = 0;
                int lowLength = 0;
                int closeLength = 0;
                double *highValues = cy_ta_input(high, &highLength);
                double *lowValues = cy_ta_input(low, &lowLength);
                double *closeValues = cy_ta_input(close, &closeLength);

                if (highValues == NULL
                    || lowValues == NULL
                    || closeValues == NULL
                    || highLength != lowLength
                    || highLength != closeLength) {
                    free(highValues);
                    free(lowValues);
                    free(closeValues);
                    return cy_array_new();
                }

                double *output = cy_ta_alloc(highLength);

                if (output == NULL) {
                    free(highValues);
                    free(lowValues);
                    free(closeValues);
                    return cy_array_new();
                }

                int begin = 0;
                int count = 0;
                TA_RetCode code = TA_ATR(
                    0,
                    highLength - 1,
                    highValues,
                    lowValues,
                    closeValues,
                    (int) period,
                    &begin,
                    &count,
                    output
                );
                CyArray *result = cy_ta_result(code, output, count);

                free(output);
                free(highValues);
                free(lowValues);
                free(closeValues);

                return result;
            }

            static CyArray *cy_ta_stoch_result(
                CyArray *high,
                CyArray *low,
                CyArray *close,
                int fastK,
                int slowK,
                int slowD,
                int outputIndex
            ) {
                if (!cy_ta_ready()) {
                    return cy_array_new();
                }

                int highLength = 0;
                int lowLength = 0;
                int closeLength = 0;
                double *highValues = cy_ta_input(high, &highLength);
                double *lowValues = cy_ta_input(low, &lowLength);
                double *closeValues = cy_ta_input(close, &closeLength);

                if (highValues == NULL
                    || lowValues == NULL
                    || closeValues == NULL
                    || highLength != lowLength
                    || highLength != closeLength) {
                    free(highValues);
                    free(lowValues);
                    free(closeValues);
                    return cy_array_new();
                }

                double *slowKValues = cy_ta_alloc(highLength);
                double *slowDValues = cy_ta_alloc(highLength);

                if (slowKValues == NULL || slowDValues == NULL) {
                    free(slowKValues);
                    free(slowDValues);
                    free(highValues);
                    free(lowValues);
                    free(closeValues);
                    return cy_array_new();
                }

                int begin = 0;
                int count = 0;
                TA_RetCode code = TA_STOCH(
                    0,
                    highLength - 1,
                    highValues,
                    lowValues,
                    closeValues,
                    fastK,
                    slowK,
                    TA_MAType_SMA,
                    slowD,
                    TA_MAType_SMA,
                    &begin,
                    &count,
                    slowKValues,
                    slowDValues
                );

                double *selected = slowKValues;

                if (outputIndex == 1) {
                    selected = slowDValues;
                }

                CyArray *result = cy_ta_result(code, selected, count);

                free(slowKValues);
                free(slowDValues);
                free(highValues);
                free(lowValues);
                free(closeValues);

                return result;
            }

            static CyArray *fn_ta_stoch_k(
                CyArray *high,
                CyArray *low,
                CyArray *close,
                cy_int fastK,
                cy_int slowK,
                cy_int slowD
            ) {
                return cy_ta_stoch_result(
                    high,
                    low,
                    close,
                    (int) fastK,
                    (int) slowK,
                    (int) slowD,
                    0
                );
            }

            static CyArray *fn_ta_stoch_d(
                CyArray *high,
                CyArray *low,
                CyArray *close,
                cy_int fastK,
                cy_int slowK,
                cy_int slowD
            ) {
                return cy_ta_stoch_result(
                    high,
                    low,
                    close,
                    (int) fastK,
                    (int) slowK,
                    (int) slowD,
                    1
                );
            }

            static CyArray *fn_ta_obv(CyArray *close, CyArray *volume)
            {
                if (!cy_ta_ready()) {
                    return cy_array_new();
                }

                int closeLength = 0;
                int volumeLength = 0;
                double *closeValues = cy_ta_input(close, &closeLength);
                double *volumeValues = cy_ta_input(volume, &volumeLength);

                if (closeValues == NULL
                    || volumeValues == NULL
                    || closeLength != volumeLength) {
                    free(closeValues);
                    free(volumeValues);
                    return cy_array_new();
                }

                double *output = cy_ta_alloc(closeLength);

                if (output == NULL) {
                    free(closeValues);
                    free(volumeValues);
                    return cy_array_new();
                }

                int begin = 0;
                int count = 0;
                TA_RetCode code = TA_OBV(
                    0,
                    closeLength - 1,
                    closeValues,
                    volumeValues,
                    &begin,
                    &count,
                    output
                );
                CyArray *result = cy_ta_result(code, output, count);

                free(output);
                free(closeValues);
                free(volumeValues);

                return result;
            }

            static cy_int fn_ta_sma_lookback(cy_int period)
            {
                return (cy_int) TA_SMA_Lookback((int) period);
            }

            static cy_int fn_ta_ema_lookback(cy_int period)
            {
                return (cy_int) TA_EMA_Lookback((int) period);
            }

            static cy_int fn_ta_rsi_lookback(cy_int period)
            {
                return (cy_int) TA_RSI_Lookback((int) period);
            }

            static cy_int fn_ta_macd_lookback(
                cy_int fast,
                cy_int slow,
                cy_int signal
            ) {
                return (cy_int) TA_MACD_Lookback(
                    (int) fast,
                    (int) slow,
                    (int) signal
                );
            }

            static cy_int fn_ta_bbands_lookback(
                cy_int period,
                cy_float deviations
            ) {
                return (cy_int) TA_BBANDS_Lookback(
                    (int) period,
                    (double) deviations,
                    (double) deviations,
                    TA_MAType_SMA
                );
            }

            static cy_int fn_ta_atr_lookback(cy_int period)
            {
                return (cy_int) TA_ATR_Lookback((int) period);
            }

            static cy_int fn_ta_stoch_lookback(
                cy_int fastK,
                cy_int slowK,
                cy_int slowD
            ) {
                return (cy_int) TA_STOCH_Lookback(
                    (int) fastK,
                    (int) slowK,
                    TA_MAType_SMA,
                    (int) slowD,
                    TA_MAType_SMA
                );
            }

            static cy_int fn_ta_obv_lookback(void)
            {
                return (cy_int) TA_OBV_Lookback();
            }
            C;
    }

    public function pkgConfig(): ?string
    {
        return 'ta-lib';
    }

    public function linkFlags(): string
    {
        return '-lta-lib';
    }

    public function flatpakLibraries(): array
    {
        return ['libta-lib.so.1'];
    }
}
