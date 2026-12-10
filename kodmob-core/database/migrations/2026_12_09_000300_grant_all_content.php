<?php

use App\Core\Content\ContentScope;
use Illuminate\Database\Migrations\Migration;

/*
 * Kapsam politikası (6.0 aşama 3c, K6, K45): "herkesin içeriği" yetkisi (km_all_content) yeni. Yetkileri projede
 * değiştirilmiş ya da projede eklenmiş, içerik düzenleyen rollere verilir ki yükseltmede davranışları değişmesin;
 * Yazar hariç (kendi kapsamında). Hazır roller yetkiyi tanımdan alır.
 */
return new class extends Migration
{
    public function up(): void
    {
        ContentScope::grantToStoredRoles();
    }

    /** Geri dönüşte yetki rollerde kalır; tanımı olmayan yetki zaten yok sayılır. */
    public function down(): void {}
};
