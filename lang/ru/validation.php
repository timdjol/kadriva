<?php

// Rules that are not listed here fall back to the English text of the framework.
return [
    'accepted' => 'Нужно отметить «:attribute».',
    'alpha_dash' => 'В поле «:attribute» допустимы только буквы, цифры, дефис и подчёркивание.',
    'array' => 'Поле «:attribute» должно быть списком.',
    'between' => [
        'array' => 'В поле «:attribute» должно быть от :min до :max элементов.',
        'numeric' => 'Значение поля «:attribute» должно быть от :min до :max.',
        'string' => 'Длина поля «:attribute» должна быть от :min до :max символов.',
    ],
    'boolean' => 'Поле «:attribute» должно быть «да» или «нет».',
    'confirmed' => 'Значения в поле «:attribute» и в его повторе не совпадают.',
    'current_password' => 'Неверный пароль.',
    'date' => 'В поле «:attribute» должна быть дата.',
    'digits' => 'В поле «:attribute» должно быть :digits цифр.',
    'email' => 'В поле «:attribute» должен быть адрес электронной почты.',
    'enum' => 'Выбрано недопустимое значение поля «:attribute».',
    'exists' => 'Выбрано недопустимое значение поля «:attribute».',
    'in' => 'Выбрано недопустимое значение поля «:attribute».',
    'integer' => 'В поле «:attribute» должно быть целое число.',
    'max' => [
        'array' => 'В поле «:attribute» допустимо элементов: не больше :max.',
        'file' => 'Размер файла «:attribute» — не больше :max КБ.',
        'numeric' => 'Значение поля «:attribute» не может быть больше :max.',
        'string' => 'Допустимая длина поля «:attribute» (символов): до :max.',
    ],
    'min' => [
        'array' => 'В поле «:attribute» должно быть элементов: не меньше :min.',
        'file' => 'Размер файла «:attribute» — не меньше :min КБ.',
        'numeric' => 'Значение поля «:attribute» не может быть меньше :min.',
        'string' => 'Минимальная длина поля «:attribute» (символов): :min.',
    ],
    'not_in' => 'Выбрано недопустимое значение поля «:attribute».',
    'numeric' => 'В поле «:attribute» должно быть число.',
    'regex' => 'Неверный формат поля «:attribute».',
    'required' => 'Заполните поле «:attribute».',
    'required_if' => 'Заполните поле «:attribute».',
    'same' => 'Значения полей «:attribute» и «:other» должны совпадать.',
    'size' => [
        'array' => 'В поле «:attribute» должно быть элементов: :size.',
        'numeric' => 'Значение поля «:attribute» должно быть равно :size.',
        'string' => 'Длина поля «:attribute» должна быть равна :size (символов).',
    ],
    'starts_with' => 'Поле «:attribute» должно начинаться с: :values.',
    'string' => 'Поле «:attribute» должно быть текстом.',
    'unique' => 'Такое значение поля «:attribute» уже занято.',
    'url' => 'В поле «:attribute» должна быть ссылка.',

    'custom' => [
        'email' => ['unique' => 'Этот email уже зарегистрирован.'],
        'password' => ['confirmed' => 'Пароли не совпадают.'],
    ],

    'attributes' => [
        'name' => 'Имя',
        'email' => 'Электронная почта',
        'password' => 'Пароль',
        'country_code' => 'Страна',
        'q' => 'Поиск',
        'page' => 'Страница',
        'genre' => 'Жанр',
        'year' => 'Год',
        'rating' => 'Рейтинг',
        'type' => 'Тип',
        'sort' => 'Сортировка',
    ],
];
