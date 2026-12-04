<?php

declare(strict_types=1);

/**
 * Indicateurs techniques TA-Lib natifs.
 *
 *   PKG_CONFIG_PATH=/chemin/ta-lib/lib/pkgconfig \
 *   bin/cyonima-compile --project=. --php=examples/native-talib.php --emit=elf
 *   LD_LIBRARY_PATH=/chemin/ta-lib/lib ./dist/native-talib
 */

$close = [];
$high = [];
$low = [];

for ($index = 1; $index <= 60; $index = $index + 1) {
    $close[] = floatval($index);
    $high[] = floatval($index + 1);
    $low[] = floatval($index - 1);
}

$sma = ta_sma($close, 5);
$rsi = ta_rsi($close, 14);
$macd = ta_macd($close, 12, 26, 9);
$atr = ta_atr($high, $low, $close, 14);

echo 'SMA(5)  : ', count($sma), ' valeurs, dernière = ',
    $sma[count($sma) - 1], "\n";
echo 'RSI(14) : ', count($rsi), ' valeurs, dernière = ',
    $rsi[count($rsi) - 1], "\n";
echo 'MACD    : ', count($macd), ' valeurs, dernière = ',
    $macd[count($macd) - 1], "\n";
echo 'ATR(14) : ', count($atr), ' valeurs, dernière = ',
    $atr[count($atr) - 1], "\n";
echo 'Lookbacks : SMA=', ta_sma_lookback(5),
    ' RSI=', ta_rsi_lookback(14),
    ' MACD=', ta_macd_lookback(12, 26, 9), "\n";
