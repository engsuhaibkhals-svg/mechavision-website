<?php
/**
 * Mechavision Tools — pure calculation library + history/registry DB helpers.
 *
 * The mv_tool_* calculation functions are pure (no I/O, no globals) so they
 * can be unit-tested from the CLI (see tests.php) and mirror the client-side
 * calculators in module.js. DB helpers are defensive: if the platform
 * helpers (db()/table_exists()) are unavailable or the schema.sql tables have
 * not been imported yet, they return empty/false and every tool still works.
 */
declare(strict_types=1);

/* =====================================================================
 * Registry — single source of truth for tool ids / categories / order.
 * schema.sql seeds the same ids into mv_tool_registry.
 * ===================================================================== */

/** @return array<string,string> tool id => category */
function mv_tools_registry(): array
{
    return [
        'ohm'       => 'electrical',
        'divider'   => 'electrical',
        'led'       => 'electrical',
        'resistor'  => 'electrical',
        'wire'      => 'electrical',
        'battery'   => 'electrical',
        'torque'    => 'mechanical',
        'gear'      => 'mechanical',
        'belt'      => 'mechanical',
        'beam'      => 'mechanical',
        'spring'    => 'mechanical',
        'pid'       => 'control',
        'units'     => 'mechanical',
        'qr'        => 'dev',
        'password'  => 'dev',
        'markdown'  => 'dev',
        'json'      => 'dev',
        'regex'     => 'dev',
        'encode'    => 'dev',
        'timestamp' => 'dev',
        'uuidhash'  => 'dev',
        'palette'   => 'design',
        'aspect'    => 'design',
        'subnet'    => 'network',
    ];
}

function mv_tool_exists(string $id): bool
{
    return array_key_exists($id, mv_tools_registry());
}

/* =====================================================================
 * Electrical
 * ===================================================================== */

/**
 * Ohm's law + power. Provide any two of V, I, R, P (null = unknown);
 * returns all four. Throws InvalidArgumentException on impossible input.
 *
 * @return array{v:float,i:float,r:float,p:float}
 */
function mv_tool_ohm(?float $v, ?float $i, ?float $r, ?float $p): array
{
    $known = array_filter(['v' => $v, 'i' => $i, 'r' => $r, 'p' => $p],
        static fn($x) => $x !== null);
    if (count($known) < 2) {
        throw new InvalidArgumentException('Provide at least two of V, I, R, P.');
    }
    foreach ($known as $k => $x) {
        if (!is_finite($x) || $x < 0) {
            throw new InvalidArgumentException("Value $k must be a finite number >= 0.");
        }
    }
    if ($r !== null && $r == 0.0 && ($v ?? 0) > 0) {
        throw new InvalidArgumentException('Resistance cannot be zero with a voltage applied.');
    }
    // Reduce every pair to V and I first.
    if ($v !== null && $i !== null) {
        // already have both
    } elseif ($v !== null && $r !== null) {
        if ($r == 0.0) throw new InvalidArgumentException('Resistance cannot be zero.');
        $i = $v / $r;
    } elseif ($v !== null && $p !== null) {
        if ($v == 0.0) throw new InvalidArgumentException('Voltage cannot be zero here.');
        $i = $p / $v;
    } elseif ($i !== null && $r !== null) {
        $v = $i * $r;
    } elseif ($i !== null && $p !== null) {
        if ($i == 0.0) throw new InvalidArgumentException('Current cannot be zero here.');
        $v = $p / $i;
    } elseif ($r !== null && $p !== null) {
        if ($r == 0.0) throw new InvalidArgumentException('Resistance cannot be zero.');
        $i = sqrt($p / $r);
        $v = $i * $r;
    }
    $r = ($i != 0.0) ? $v / $i : ($r ?? 0.0);
    $p = $v * $i;
    return ['v' => (float)$v, 'i' => (float)$i, 'r' => (float)$r, 'p' => (float)$p];
}

/**
 * Resistive voltage divider.
 *
 * @return array{vout:float,current:float,p_r1:float,p_r2:float,ratio:float}
 */
function mv_tool_divider(float $vin, float $r1, float $r2): array
{
    if ($r1 < 0 || $r2 < 0 || ($r1 + $r2) <= 0) {
        throw new InvalidArgumentException('R1 and R2 must be >= 0 and not both zero.');
    }
    $current = $vin / ($r1 + $r2);
    $vout = $vin * $r2 / ($r1 + $r2);
    return [
        'vout'    => $vout,
        'current' => $current,
        'p_r1'    => $current * $current * $r1,
        'p_r2'    => $current * $current * $r2,
        'ratio'   => $r2 / ($r1 + $r2),
    ];
}

/** Solve R2 for a target Vout given Vin and R1. */
function mv_tool_divider_solve_r2(float $vin, float $r1, float $vout): float
{
    if ($vin == 0.0 || $vout < 0 || $vout >= abs($vin)) {
        throw new InvalidArgumentException('Target Vout must be between 0 and Vin.');
    }
    if ($r1 <= 0) throw new InvalidArgumentException('R1 must be > 0.');
    return $r1 * $vout / ($vin - $vout);
}

/**
 * LED series resistor.
 *
 * @return array{r:float,p_resistor:float,p_led:float,nearest_e12:float}
 */
function mv_tool_led(float $vsupply, float $vf, float $currentMa): array
{
    if ($currentMa <= 0) throw new InvalidArgumentException('LED current must be > 0 mA.');
    if ($vsupply <= $vf) {
        throw new InvalidArgumentException('Supply voltage must exceed LED forward voltage.');
    }
    $i = $currentMa / 1000.0;
    $r = ($vsupply - $vf) / $i;
    return [
        'r'           => $r,
        'p_resistor'  => ($vsupply - $vf) * $i,
        'p_led'       => $vf * $i,
        'nearest_e12' => mv_tool_nearest_e12($r),
    ];
}

/** Nearest E12 preferred value (>= the value, the safe choice for LED resistors). */
function mv_tool_nearest_e12(float $value): float
{
    if ($value <= 0) throw new InvalidArgumentException('Value must be > 0.');
    $base = [1.0, 1.2, 1.5, 1.8, 2.2, 2.7, 3.3, 3.9, 4.7, 5.6, 6.8, 8.2];
    $decade = floor(log10($value));
    foreach ([$decade, $decade + 1] as $d) {
        foreach ($base as $b) {
            $candidate = $b * (10 ** $d);
            if ($candidate >= $value * 0.999999) return $candidate;
        }
    }
    return 10 ** ($decade + 1);
}

/* ---- Resistor colour codes ---------------------------------------- */

/** @return array<string,array{digit:?int,multiplier:?float,tolerance:?float,tempco:?int,hex:string}> */
function mv_tool_resistor_colours(): array
{
    return [
        'black'  => ['digit' => 0,    'multiplier' => 1.0,      'tolerance' => null, 'tempco' => null, 'hex' => '#111111'],
        'brown'  => ['digit' => 1,    'multiplier' => 10.0,     'tolerance' => 1.0,  'tempco' => 100,  'hex' => '#7b3f16'],
        'red'    => ['digit' => 2,    'multiplier' => 100.0,    'tolerance' => 2.0,  'tempco' => 50,   'hex' => '#d32f2f'],
        'orange' => ['digit' => 3,    'multiplier' => 1000.0,   'tolerance' => null, 'tempco' => 15,   'hex' => '#ef7d1a'],
        'yellow' => ['digit' => 4,    'multiplier' => 10000.0,  'tolerance' => null, 'tempco' => 25,   'hex' => '#f7c948'],
        'green'  => ['digit' => 5,    'multiplier' => 100000.0, 'tolerance' => 0.5,  'tempco' => 20,   'hex' => '#2e9e4f'],
        'blue'   => ['digit' => 6,    'multiplier' => 1.0e6,    'tolerance' => 0.25, 'tempco' => 10,   'hex' => '#2456c8'],
        'violet' => ['digit' => 7,    'multiplier' => 1.0e7,    'tolerance' => 0.1,  'tempco' => 5,    'hex' => '#7d3fc9'],
        'grey'   => ['digit' => 8,    'multiplier' => 1.0e8,    'tolerance' => 0.05, 'tempco' => null, 'hex' => '#8a8f98'],
        'white'  => ['digit' => 9,    'multiplier' => 1.0e9,    'tolerance' => null, 'tempco' => null, 'hex' => '#f5f5f5'],
        'gold'   => ['digit' => null, 'multiplier' => 0.1,      'tolerance' => 5.0,  'tempco' => null, 'hex' => '#c9a227'],
        'silver' => ['digit' => null, 'multiplier' => 0.01,     'tolerance' => 10.0, 'tempco' => null, 'hex' => '#c0c4cc'],
    ];
}

/**
 * Decode a 4, 5 or 6-band resistor from colour names.
 * 4-band: digit digit multiplier tolerance
 * 5-band: digit digit digit multiplier tolerance
 * 6-band: digit digit digit multiplier tolerance tempco(ppm/K)
 *
 * @param string[] $bands
 * @return array{ohms:float,tolerance:float,min:float,max:float,tempco:?int,formatted:string}
 */
function mv_tool_resistor_decode(array $bands): array
{
    $colours = mv_tool_resistor_colours();
    $bands = array_values(array_map(static fn($b) => strtolower(trim((string)$b)), $bands));
    $n = count($bands);
    if (!in_array($n, [4, 5, 6], true)) {
        throw new InvalidArgumentException('A resistor has 4, 5 or 6 bands.');
    }
    foreach ($bands as $b) {
        if (!isset($colours[$b])) throw new InvalidArgumentException("Unknown colour: $b");
    }
    $digitCount = ($n === 4) ? 2 : 3;
    $value = 0;
    for ($k = 0; $k < $digitCount; $k++) {
        $d = $colours[$bands[$k]]['digit'];
        if ($d === null) throw new InvalidArgumentException("Band " . ($k + 1) . " cannot be {$bands[$k]}.");
        $value = $value * 10 + $d;
    }
    $multiplier = $colours[$bands[$digitCount]]['multiplier'];
    $tolerance = $colours[$bands[$digitCount + 1]]['tolerance'];
    if ($multiplier === null) throw new InvalidArgumentException('Invalid multiplier band.');
    if ($tolerance === null) throw new InvalidArgumentException('Invalid tolerance band.');
    $tempco = null;
    if ($n === 6) {
        $tempco = $colours[$bands[5]]['tempco'];
        if ($tempco === null) throw new InvalidArgumentException('Invalid temperature-coefficient band.');
    }
    $ohms = $value * $multiplier;
    return [
        'ohms'      => $ohms,
        'tolerance' => $tolerance,
        'min'       => $ohms * (1 - $tolerance / 100),
        'max'       => $ohms * (1 + $tolerance / 100),
        'tempco'    => $tempco,
        'formatted' => mv_tool_format_ohms($ohms),
    ];
}

/** Human format: 470 Ω, 4.7 kΩ, 1 MΩ … */
function mv_tool_format_ohms(float $ohms): string
{
    if ($ohms >= 1.0e6) return rtrim(rtrim(number_format($ohms / 1.0e6, 3, '.', ''), '0'), '.') . ' MΩ';
    if ($ohms >= 1000)  return rtrim(rtrim(number_format($ohms / 1000, 3, '.', ''), '0'), '.') . ' kΩ';
    return rtrim(rtrim(number_format($ohms, 3, '.', ''), '0'), '.') . ' Ω';
}

/* ---- Wire gauge (AWG) ---------------------------------------------- */

/**
 * AWG properties. Diameter from the AWG geometric definition,
 * resistance for copper at 20 °C, ampacity = conservative chassis-wiring
 * figure commonly tabulated (single conductor, 30 °C ambient).
 *
 * @return array{awg:int,diameter_mm:float,area_mm2:float,ohm_per_km:float,ampacity:float}
 */
function mv_tool_wire(int $awg): array
{
    if ($awg < 0 || $awg > 40) throw new InvalidArgumentException('AWG must be between 0 and 40.');
    $diameter = 0.127 * (92 ** ((36 - $awg) / 39));       // mm
    $area = M_PI * $diameter * $diameter / 4;               // mm²
    $ohmPerKm = 17.241 / $area;                             // copper ρ=1.7241e-8 Ω·m
    $ampacityTable = [0=>150,2=>115,4=>85,6=>65,8=>50,10=>40,12=>30,14=>25,
        16=>18,18=>14,20=>11,22=>7,24=>3.5,26=>2.2,28=>1.4,30=>0.86];
    $ampacity = null;
    foreach ($ampacityTable as $g => $a) {                  // interpolate on log scale
        if ($awg === $g) { $ampacity = (float)$a; break; }
    }
    if ($ampacity === null) {
        $keys = array_keys($ampacityTable);
        if ($awg < $keys[0]) $ampacity = (float)$ampacityTable[$keys[0]];
        elseif ($awg > end($keys)) $ampacity = 0.5;
        else {
            for ($k = 0; $k < count($keys) - 1; $k++) {
                if ($awg > $keys[$k] && $awg < $keys[$k + 1]) {
                    $f = ($awg - $keys[$k]) / ($keys[$k + 1] - $keys[$k]);
                    $ampacity = exp(log($ampacityTable[$keys[$k]]) * (1 - $f)
                                  + log($ampacityTable[$keys[$k + 1]]) * $f);
                    break;
                }
            }
        }
    }
    return ['awg' => $awg, 'diameter_mm' => $diameter, 'area_mm2' => $area,
            'ohm_per_km' => $ohmPerKm, 'ampacity' => (float)$ampacity];
}

/** Voltage drop (both conductors) for a DC run. */
function mv_tool_voltage_drop(int $awg, float $current, float $lengthM): float
{
    if ($current < 0 || $lengthM < 0) throw new InvalidArgumentException('Current/length must be >= 0.');
    return 2 * $lengthM * $current * mv_tool_wire($awg)['ohm_per_km'] / 1000;
}

/** Battery runtime in hours. */
function mv_tool_battery_hours(float $capacityMah, float $loadMa, float $efficiencyPct = 100.0): float
{
    if ($capacityMah <= 0 || $loadMa <= 0) throw new InvalidArgumentException('Capacity and load must be > 0.');
    if ($efficiencyPct <= 0 || $efficiencyPct > 100) throw new InvalidArgumentException('Efficiency must be 1–100%.');
    return $capacityMah / $loadMa * ($efficiencyPct / 100);
}

/* =====================================================================
 * Mechanical
 * ===================================================================== */

/**
 * Torque / power / speed: P = T·ω, ω = 2π·rpm/60.
 * Provide any two (null = unknown).
 *
 * @return array{torque_nm:float,power_w:float,power_hp:float,rpm:float,omega:float}
 */
function mv_tool_torque(?float $torqueNm, ?float $powerW, ?float $rpm): array
{
    $known = array_filter([$torqueNm, $powerW, $rpm], static fn($x) => $x !== null);
    if (count($known) < 2) throw new InvalidArgumentException('Provide at least two of torque, power, rpm.');
    if ($torqueNm !== null && $rpm !== null) {
        $powerW = $torqueNm * 2 * M_PI * $rpm / 60;
    } elseif ($powerW !== null && $rpm !== null) {
        if ($rpm == 0.0) throw new InvalidArgumentException('rpm cannot be zero here.');
        $torqueNm = $powerW * 60 / (2 * M_PI * $rpm);
    } elseif ($powerW !== null && $torqueNm !== null) {
        if ($torqueNm == 0.0) throw new InvalidArgumentException('Torque cannot be zero here.');
        $rpm = $powerW * 60 / (2 * M_PI * $torqueNm);
    }
    return [
        'torque_nm' => (float)$torqueNm,
        'power_w'   => (float)$powerW,
        'power_hp'  => (float)$powerW / 745.699872,
        'rpm'       => (float)$rpm,
        'omega'     => 2 * M_PI * (float)$rpm / 60,
    ];
}

/**
 * Gear pair. Ratio = driven/driver teeth; output speed falls as ratio rises.
 *
 * @return array{ratio:float,output_rpm:float,output_torque:float,centre_module:float}
 */
function mv_tool_gear(float $teethIn, float $teethOut, float $inputRpm,
                      float $inputTorque = 0.0, float $efficiencyPct = 100.0): array
{
    if ($teethIn <= 0 || $teethOut <= 0) throw new InvalidArgumentException('Tooth counts must be > 0.');
    if ($efficiencyPct <= 0 || $efficiencyPct > 100) throw new InvalidArgumentException('Efficiency must be 1–100%.');
    $ratio = $teethOut / $teethIn;
    return [
        'ratio'         => $ratio,
        'output_rpm'    => $inputRpm / $ratio,
        'output_torque' => $inputTorque * $ratio * $efficiencyPct / 100,
        'centre_module' => ($teethIn + $teethOut) / 2, // centre distance = module × this
    ];
}

/**
 * Open belt drive: ratio, output rpm, belt length, wrap angle on small pulley.
 * Diameters and centre distance in the same unit (mm in the UI).
 *
 * @return array{ratio:float,output_rpm:float,belt_length:float,wrap_deg:float,belt_speed_ms:?float}
 */
function mv_tool_belt(float $dIn, float $dOut, float $centre, float $inputRpm = 0.0): array
{
    if ($dIn <= 0 || $dOut <= 0 || $centre <= 0) {
        throw new InvalidArgumentException('Pulley diameters and centre distance must be > 0.');
    }
    if ($centre <= abs($dOut - $dIn) / 2) {
        throw new InvalidArgumentException('Centre distance too small for these pulleys.');
    }
    $ratio = $dOut / $dIn;
    $length = 2 * $centre + M_PI * ($dIn + $dOut) / 2
            + (($dOut - $dIn) ** 2) / (4 * $centre);
    $wrap = 180 - 2 * rad2deg(asin(abs($dOut - $dIn) / (2 * $centre)));
    return [
        'ratio'        => $ratio,
        'output_rpm'   => $inputRpm / $ratio,
        'belt_length'  => $length,
        'wrap_deg'     => $wrap,
        'belt_speed_ms'=> $inputRpm > 0 ? M_PI * ($dIn / 1000) * $inputRpm / 60 : null,
    ];
}

/**
 * Beam deflection for the four classic cases.
 * $load: point force (N) or distributed load (N/m) depending on $type.
 * $length m, $e Pa, $i m⁴. Returns deflection in metres.
 *
 * Types: cantilever_point, cantilever_udl, simply_point, simply_udl,
 *        fixed_point (both ends fixed, centre point load).
 *
 * @return array{deflection_m:float,deflection_mm:float,max_moment:float,reaction:float}
 */
function mv_tool_beam(string $type, float $load, float $length, float $e, float $i): array
{
    if ($length <= 0 || $e <= 0 || $i <= 0) throw new InvalidArgumentException('L, E and I must be > 0.');
    $L = $length; $EI = $e * $i;
    switch ($type) {
        case 'cantilever_point':            // δ = PL³/3EI
            $delta = $load * $L ** 3 / (3 * $EI);
            $moment = $load * $L; $reaction = $load; break;
        case 'cantilever_udl':              // δ = wL⁴/8EI
            $delta = $load * $L ** 4 / (8 * $EI);
            $moment = $load * $L * $L / 2; $reaction = $load * $L; break;
        case 'simply_point':                // δ = PL³/48EI (centre)
            $delta = $load * $L ** 3 / (48 * $EI);
            $moment = $load * $L / 4; $reaction = $load / 2; break;
        case 'simply_udl':                  // δ = 5wL⁴/384EI
            $delta = 5 * $load * $L ** 4 / (384 * $EI);
            $moment = $load * $L * $L / 8; $reaction = $load * $L / 2; break;
        case 'fixed_point':                 // δ = PL³/192EI (centre)
            $delta = $load * $L ** 3 / (192 * $EI);
            $moment = $load * $L / 8; $reaction = $load / 2; break;
        default:
            throw new InvalidArgumentException("Unknown beam type: $type");
    }
    return ['deflection_m' => $delta, 'deflection_mm' => $delta * 1000,
            'max_moment' => $moment, 'reaction' => $reaction];
}

/** Second moment of area for common sections (dimensions in metres). */
function mv_tool_inertia(string $section, float $a, float $b = 0.0): float
{
    if ($a <= 0) throw new InvalidArgumentException('Dimension must be > 0.');
    return match ($section) {
        'rectangle' => $a * ($b ** 3) / 12,          // a=width, b=height
        'circle'    => M_PI * ($a ** 4) / 64,        // a=diameter
        'tube'      => M_PI * (($a ** 4) - ($b ** 4)) / 64, // a=outer Ø, b=inner Ø
        default     => throw new InvalidArgumentException("Unknown section: $section"),
    };
}

/**
 * Helical compression spring.
 * d wire Ø, D mean coil Ø (same unit, mm in UI), n active coils,
 * G shear modulus (GPa), deflection in mm.
 *
 * @return array{rate_n_per_mm:float,index:float,force_n:float,shear_mpa:float,solid_height_mm:float}
 */
function mv_tool_spring(float $d, float $D, float $n, float $gGpa = 79.3, float $deflectionMm = 0.0): array
{
    if ($d <= 0 || $D <= $d || $n <= 0 || $gGpa <= 0) {
        throw new InvalidArgumentException('Need 0 < d < D, n > 0, G > 0.');
    }
    $g = $gGpa * 1000;                                  // N/mm² (MPa)
    $rate = $g * ($d ** 4) / (8 * ($D ** 3) * $n);      // N/mm
    $index = $D / $d;
    $wahl = (4 * $index - 1) / (4 * $index - 4) + 0.615 / $index;
    $force = $rate * $deflectionMm;
    $shear = $wahl * 8 * $force * $D / (M_PI * ($d ** 3)); // MPa
    return [
        'rate_n_per_mm'   => $rate,
        'index'           => $index,
        'force_n'         => $force,
        'shear_mpa'       => $shear,
        'solid_height_mm' => ($n + 2) * $d,              // closed ends approximation
    ];
}

/* =====================================================================
 * Units
 * ===================================================================== */

/** @return array<string,array<string,float>> category => unit => factor to SI base (temperature handled separately) */
function mv_tool_unit_table(): array
{
    return [
        'length'   => ['mm' => 0.001, 'cm' => 0.01, 'm' => 1.0, 'km' => 1000.0,
                       'in' => 0.0254, 'ft' => 0.3048, 'yd' => 0.9144, 'mi' => 1609.344],
        'mass'     => ['g' => 0.001, 'kg' => 1.0, 't' => 1000.0,
                       'oz' => 0.028349523125, 'lb' => 0.45359237],
        'force'    => ['N' => 1.0, 'kN' => 1000.0, 'kgf' => 9.80665, 'lbf' => 4.4482216152605],
        'pressure' => ['Pa' => 1.0, 'kPa' => 1000.0, 'MPa' => 1.0e6, 'bar' => 1.0e5,
                       'psi' => 6894.757293168, 'atm' => 101325.0],
        'energy'   => ['J' => 1.0, 'kJ' => 1000.0, 'Wh' => 3600.0, 'kWh' => 3.6e6,
                       'cal' => 4.184, 'kcal' => 4184.0],
        'power'    => ['W' => 1.0, 'kW' => 1000.0, 'hp' => 745.699872, 'PS' => 735.49875],
        'speed'    => ['m/s' => 1.0, 'km/h' => 1 / 3.6, 'mph' => 0.44704, 'kn' => 0.514444],
        'torque'   => ['N·m' => 1.0, 'N·cm' => 0.01, 'kgf·m' => 9.80665, 'lbf·ft' => 1.355817948],
    ];
}

function mv_tool_convert(float $value, string $category, string $from, string $to): float
{
    if ($category === 'temperature') {
        $celsius = match ($from) {
            'C' => $value,
            'F' => ($value - 32) * 5 / 9,
            'K' => $value - 273.15,
            default => throw new InvalidArgumentException("Unknown temperature unit: $from"),
        };
        return match ($to) {
            'C' => $celsius,
            'F' => $celsius * 9 / 5 + 32,
            'K' => $celsius + 273.15,
            default => throw new InvalidArgumentException("Unknown temperature unit: $to"),
        };
    }
    $table = mv_tool_unit_table();
    if (!isset($table[$category][$from], $table[$category][$to])) {
        throw new InvalidArgumentException("Unknown conversion: $category $from->$to");
    }
    return $value * $table[$category][$from] / $table[$category][$to];
}

/* =====================================================================
 * Control — PID step response on a first-order plant (mirrors module.js)
 * Plant: dy/dt = (K·u − y)/τ. Controller: u = Kp·e + Ki·∫e + Kd·de/dt
 * (derivative on measurement to avoid setpoint kick).
 * ===================================================================== */

/**
 * @return array{samples:array<int,array{t:float,y:float,u:float}>,overshoot_pct:float,
 *               settling_time:?float,steady_error:float,peak:float}
 */
function mv_tool_pid_sim(float $kp, float $ki, float $kd, float $plantK = 1.0,
                         float $tau = 1.0, float $setpoint = 1.0,
                         float $duration = 10.0, float $dt = 0.01): array
{
    if ($tau <= 0 || $dt <= 0 || $duration <= 0) {
        throw new InvalidArgumentException('tau, dt and duration must be > 0.');
    }
    $steps = (int)round($duration / $dt);
    if ($steps > 200000) throw new InvalidArgumentException('Simulation too long.');
    $y = 0.0; $integral = 0.0; $prevY = 0.0; $peak = 0.0;
    $samples = [];
    $recordEvery = max(1, (int)floor($steps / 500));
    for ($s = 0; $s <= $steps; $s++) {
        $t = $s * $dt;
        $error = $setpoint - $y;
        $integral += $error * $dt;
        $deriv = -($y - $prevY) / $dt;                 // derivative on measurement
        $u = $kp * $error + $ki * $integral + $kd * $deriv;
        if ($s % $recordEvery === 0) $samples[] = ['t' => $t, 'y' => $y, 'u' => $u];
        $peak = max($peak, $y);
        $prevY = $y;
        $y += $dt * ($plantK * $u - $y) / $tau;        // Euler integration
        if (!is_finite($y) || abs($y) > 1.0e9) break;   // unstable gains
    }
    $band = abs($setpoint) * 0.02;
    $settling = null;
    foreach (array_reverse($samples) as $sample) {
        if (abs($sample['y'] - $setpoint) > $band) { $settling = $sample['t'] + $dt; break; }
    }
    if ($settling === null && $samples) $settling = 0.0;
    $last = $samples ? end($samples)['y'] : 0.0;
    return [
        'samples'       => $samples,
        'overshoot_pct' => $setpoint != 0.0 ? max(0.0, ($peak - $setpoint) / abs($setpoint) * 100) : 0.0,
        'settling_time' => $settling,
        'steady_error'  => $setpoint - $last,
        'peak'          => $peak,
    ];
}

/* =====================================================================
 * Network — IPv4 subnet
 * ===================================================================== */

/**
 * @return array{network:string,broadcast:string,netmask:string,wildcard:string,
 *               first_host:?string,last_host:?string,total:int,usable:int,prefix:int}
 */
function mv_tool_subnet(string $ip, int $prefix): array
{
    if ($prefix < 0 || $prefix > 32) throw new InvalidArgumentException('Prefix must be 0–32.');
    $long = ip2long(trim($ip));
    if ($long === false) throw new InvalidArgumentException("Invalid IPv4 address: $ip");
    $addr = (int)sprintf('%u', $long);
    $mask = $prefix === 0 ? 0 : (0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF;
    $network = $addr & $mask;
    $broadcast = $network | (~$mask & 0xFFFFFFFF);
    $total = 2 ** (32 - $prefix);
    $usable = $prefix >= 31 ? $total : $total - 2;      // /31 point-to-point, /32 host
    $first = $prefix >= 31 ? $network : $network + 1;
    $last = $prefix >= 31 ? $broadcast : $broadcast - 1;
    $fmt = static fn(int $x): string => long2ip($x);
    return [
        'network'    => $fmt($network),
        'broadcast'  => $fmt($broadcast),
        'netmask'    => $fmt($mask),
        'wildcard'   => $fmt(~$mask & 0xFFFFFFFF),
        'first_host' => $fmt($first),
        'last_host'  => $fmt($last),
        'total'      => (int)$total,
        'usable'     => (int)$usable,
        'prefix'     => $prefix,
    ];
}

/* =====================================================================
 * Design helpers (mirrored in JS)
 * ===================================================================== */

/** Greatest common divisor (Euclid). */
function mv_tool_gcd(int $a, int $b): int
{
    $a = abs($a); $b = abs($b);
    while ($b !== 0) { [$a, $b] = [$b, $a % $b]; }
    return $a ?: 1;
}

/**
 * @return array{ratio_w:int,ratio_h:int,decimal:float}
 */
function mv_tool_aspect(float $width, float $height): array
{
    if ($width <= 0 || $height <= 0) throw new InvalidArgumentException('Width/height must be > 0.');
    $scale = 1000;
    $w = (int)round($width * $scale); $h = (int)round($height * $scale);
    $g = mv_tool_gcd($w, $h);
    // Keep the simplified ratio readable (1920x1080 -> 16:9, not 16:9 scaled).
    return ['ratio_w' => intdiv($w, $g), 'ratio_h' => intdiv($h, $g),
            'decimal' => $width / $height];
}

/** WCAG relative luminance of a #rrggbb colour. */
function mv_tool_luminance(string $hex): float
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) throw new InvalidArgumentException("Bad colour: #$hex");
    $channel = static function (int $v): float {
        $c = $v / 255;
        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * $channel(hexdec(substr($hex, 0, 2)))
         + 0.7152 * $channel(hexdec(substr($hex, 2, 2)))
         + 0.0722 * $channel(hexdec(substr($hex, 4, 2)));
}

/** WCAG contrast ratio 1..21. */
function mv_tool_contrast(string $fg, string $bg): float
{
    $l1 = mv_tool_luminance($fg); $l2 = mv_tool_luminance($bg);
    if ($l1 < $l2) [$l1, $l2] = [$l2, $l1];
    return ($l1 + 0.05) / ($l2 + 0.05);
}

/** Password entropy in bits for a charset size and length. */
function mv_tool_password_entropy(int $length, int $charsetSize): float
{
    if ($length <= 0 || $charsetSize < 2) throw new InvalidArgumentException('Bad length/charset.');
    return $length * log($charsetSize, 2);
}

/* =====================================================================
 * DB — saved history + registry enable/disable (all prepared, all
 * defensive: missing tables => tools keep working, nothing is saved).
 * ===================================================================== */

/**
 * Can we reach MySQL at all? The platform db() helper die()s on a failed
 * connection, so probe once with a short-timeout PDO first — that keeps
 * every tool working even when MySQL is down or schema.sql was never
 * imported (history/registry simply stay off).
 */
function mv_tools_db_connectable(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!function_exists('db') || !defined('DB_HOST') || !defined('DB_NAME')) {
        return $ok = false;
    }
    try {
        $probe = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            defined('DB_USER') ? DB_USER : '',
            defined('DB_PASS') ? DB_PASS : '',
            [PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $probe = null;
        $ok = true;
    } catch (Throwable $ex) {
        $ok = false;
    }
    return $ok;
}

function mv_tools_db_ready(string $table): bool
{
    return mv_tools_db_connectable()
        && function_exists('table_exists')
        && table_exists($table);
}

/**
 * Enabled tool ids. If the registry table is missing, everything is enabled.
 *
 * @return array<string,bool> id => enabled
 */
function mv_tools_enabled_map(): array
{
    $map = [];
    foreach (mv_tools_registry() as $id => $cat) $map[$id] = true;
    if (!mv_tools_db_ready('mv_tool_registry')) return $map;
    try {
        $rows = db()->query('SELECT tool_id, is_enabled FROM mv_tool_registry')->fetchAll();
        foreach ($rows as $row) {
            if (isset($map[$row['tool_id']])) $map[$row['tool_id']] = (bool)(int)$row['is_enabled'];
        }
    } catch (Throwable $ex) { /* fall back to all-enabled */ }
    return $map;
}

/** Save one result to history. Returns new id or null when unavailable. */
function mv_tool_history_save(string $toolId, string $summary, string $lang): ?int
{
    if (!mv_tool_exists($toolId)) return null;
    if (!mv_tools_db_ready('mv_tool_history')) return null;
    $summary = trim(mb_substr($summary, 0, 500));
    if ($summary === '') return null;
    try {
        $st = db()->prepare(
            'INSERT INTO mv_tool_history (tool_id, summary, lang, ip_hash) VALUES (?, ?, ?, ?)'
        );
        // Store only a salted hash of the IP — never the raw address.
        $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $toolId);
        $st->execute([$toolId, $summary, in_array($lang, ['ku', 'ar', 'en'], true) ? $lang : 'en', $ipHash]);
        return (int)db()->lastInsertId();
    } catch (Throwable $ex) {
        return null;
    }
}

/** @return array<int,array<string,mixed>> most recent saved results */
function mv_tool_history_recent(int $limit = 50): array
{
    if (!mv_tools_db_ready('mv_tool_history')) return [];
    $limit = max(1, min(500, $limit));
    try {
        $st = db()->prepare(
            'SELECT id, tool_id, summary, lang, created_at FROM mv_tool_history
             ORDER BY id DESC LIMIT ?'
        );
        $st->bindValue(1, $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** @return array{total:int,by_tool:array<string,int>,by_lang:array<string,int>,today:int} */
function mv_tool_history_stats(): array
{
    $empty = ['total' => 0, 'by_tool' => [], 'by_lang' => [], 'today' => 0];
    if (!mv_tools_db_ready('mv_tool_history')) return $empty;
    try {
        $total = (int)db()->query('SELECT COUNT(*) FROM mv_tool_history')->fetchColumn();
        $today = (int)db()->query(
            'SELECT COUNT(*) FROM mv_tool_history WHERE DATE(created_at) = CURDATE()'
        )->fetchColumn();
        $byTool = []; $byLang = [];
        foreach (db()->query('SELECT tool_id, COUNT(*) c FROM mv_tool_history GROUP BY tool_id ORDER BY c DESC') as $r) {
            $byTool[(string)$r['tool_id']] = (int)$r['c'];
        }
        foreach (db()->query('SELECT lang, COUNT(*) c FROM mv_tool_history GROUP BY lang') as $r) {
            $byLang[(string)$r['lang']] = (int)$r['c'];
        }
        return ['total' => $total, 'by_tool' => $byTool, 'by_lang' => $byLang, 'today' => $today];
    } catch (Throwable $ex) {
        return $empty;
    }
}

function mv_tool_history_delete(int $id): bool
{
    if (!mv_tools_db_ready('mv_tool_history')) return false;
    try {
        return db()->prepare('DELETE FROM mv_tool_history WHERE id = ?')->execute([$id]);
    } catch (Throwable $ex) {
        return false;
    }
}

function mv_tool_history_clear(): bool
{
    if (!mv_tools_db_ready('mv_tool_history')) return false;
    try {
        return db()->exec('DELETE FROM mv_tool_history') !== false;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Enable/disable a tool (upserts the registry row). */
function mv_tool_set_enabled(string $toolId, bool $enabled): bool
{
    if (!mv_tool_exists($toolId) || !mv_tools_db_ready('mv_tool_registry')) return false;
    try {
        $st = db()->prepare(
            'INSERT INTO mv_tool_registry (tool_id, category, is_enabled) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled)'
        );
        return $st->execute([$toolId, mv_tools_registry()[$toolId], $enabled ? 1 : 0]);
    } catch (Throwable $ex) {
        return false;
    }
}
