<?php

namespace App\Models;

enum RoleName: string
{
    case Employee = 'EMPLOYEE';
    case Technician = 'TECHNICIAN';
    case Admin = 'ADMIN';
}
