<?php

namespace App\Support;

class PresentationStudents
{
    public static function records(): array
    {
        $names = [
            'Andi Pratama', 'Nadia Putri', 'Kevin Wijaya', 'Michelle Hartono',
            'Daniel Saputra', 'Alya Maharani', 'Rizky Aditya', 'Celine Anggraini',
            'Farhan Prakoso', 'Intan Permata', 'Jason Kurniawan', 'Keisha Amelia',
            'Luthfi Ramadhan', 'Maya Kartika', 'Naufal Hidayat', 'Olivia Santoso',
            'Putra Mahendra', 'Rania Safitri',
        ];

        return array_map(fn ($name, $index) => [
            'number' => $index + 1,
            'name' => $name,
            'nim' => (string) (2602099901 + $index),
            'email' => 'student.demo'.($index + 1).'@example.test',
            'university' => $index % 2 === 0 ? 'Rangsit University' : 'Korea University',
            'country' => $index % 2 === 0 ? 'Thailand' : 'South Korea',
            'period' => 'Odd 2026/2027',
        ], $names, array_keys($names));
    }

    public static function forImportedNim(string $nim, string $period, string $name, string $university): ?array
    {
        return collect(self::records())->first(fn ($record) => $record['number'] >= 9
            && $record['nim'] === $nim && $record['period'] === $period
            && $record['name'] === $name && $record['university'] === $university);
    }
}
