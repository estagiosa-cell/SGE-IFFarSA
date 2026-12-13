<?php

use App\Models\Internship;
use App\Utils\InternshipEndDate;
use Carbon\Carbon;

test('consolidated grade ignores components with zero weight when their grade is null', function () {
    $internship = new Internship;
    $internship->internship_type_weight = 6;
    $internship->report_weight = 4;
    $internship->presentation_weight = 0;
    $internship->evaluation_grade = 5.4;
    $internship->report_grade = 3.6;
    $internship->presentation_grade = null;

    expect($internship->calculateConsolidatedGrade())->toBe(9.0);
});

test('consolidated grade handles zero supervisor or report weight', function () {
    $withoutReport = new Internship;
    $withoutReport->internship_type_weight = 6;
    $withoutReport->report_weight = 0;
    $withoutReport->presentation_weight = 4;
    $withoutReport->evaluation_grade = 5.0;
    $withoutReport->report_grade = null;
    $withoutReport->presentation_grade = 3.5;

    expect($withoutReport->calculateConsolidatedGrade())->toBe(8.5);

    $withoutSupervisor = new Internship;
    $withoutSupervisor->internship_type_weight = 0;
    $withoutSupervisor->report_weight = 5;
    $withoutSupervisor->presentation_weight = 5;
    $withoutSupervisor->evaluation_grade = null;
    $withoutSupervisor->report_grade = 4.5;
    $withoutSupervisor->presentation_grade = 4.0;

    expect($withoutSupervisor->calculateConsolidatedGrade())->toBe(8.5);
});

test('consolidated grade still returns null when a positive-weight component is missing', function () {
    $internship = new Internship;
    $internship->internship_type_weight = 6;
    $internship->report_weight = 4;
    $internship->presentation_weight = 0;
    $internship->evaluation_grade = 5.4;
    $internship->report_grade = null;
    $internship->presentation_grade = null;

    expect($internship->calculateConsolidatedGrade())->toBeNull();
});

test('internship end date respects configurable safety margin days', function () {
    $startDate = Carbon::create(2026, 3, 2); // Segunda-feira
    $weeklyHours = [0, 6, 6, 6, 6, 6, 0]; // 30h/semana
    $requiredHours = 30; // 1 semana (termina sexta 2026-03-06)

    $withoutMargin = InternshipEndDate::calculateInternshipEndDate($startDate, $weeklyHours, $requiredHours, safetyMarginDays: 0);
    $defaultMargin = InternshipEndDate::calculateInternshipEndDate($startDate, $weeklyHours, $requiredHours);
    $extendedMargin = InternshipEndDate::calculateInternshipEndDate($startDate, $weeklyHours, $requiredHours, safetyMarginDays: 14);

    expect($withoutMargin->format('Y-m-d'))->toBe('2026-03-06');
    expect($defaultMargin->format('Y-m-d'))->toBe('2026-03-13');
    expect($extendedMargin->format('Y-m-d'))->toBe('2026-03-20');
});

test('minimum age of 16 is validated against internship start date', function () {
    $birthDate = Carbon::create(2010, 6, 15);

    expect(Internship::minimumStartDateForBirthDate($birthDate)->format('Y-m-d'))->toBe('2026-06-15');
    expect(Internship::meetsMinimumAgeAtStart($birthDate, Carbon::create(2026, 6, 14)))->toBeFalse();
    expect(Internship::meetsMinimumAgeAtStart($birthDate, Carbon::create(2026, 6, 15)))->toBeTrue();
    expect(Internship::meetsMinimumAgeAtStart($birthDate, Carbon::create(2026, 7, 1)))->toBeTrue();
});
