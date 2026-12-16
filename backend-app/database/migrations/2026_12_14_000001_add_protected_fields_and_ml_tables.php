<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Téléphone des utilisateurs : stocké CHIFFRÉ (jeton Fernet ≈ 100 caractères pour un numéro).
        Schema::table('users', fn (Blueprint $t) => $t->text('phone')->nullable()->after('email'));

        // Un texte de 255 caractères chiffré dépasse 255 : les descriptions financières passent en TEXT.
        Schema::table('expenses', fn (Blueprint $t) => $t->text('description')->change());
        Schema::table('revenues', fn (Blueprint $t) => $t->text('description')->change());

        // Relevés quotidiens que les tables existantes ne couvrent pas (eau, aliment mesurés) ; mortalité/pesées sont RÉUTILISÉES.
        Schema::create('flock_daily_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('flock_id')->constrained()->cascadeOnDelete();
            $t->date('recorded_at');
            $t->decimal('feed_consumption_kg', 10, 3)->nullable();
            $t->decimal('water_consumption_l', 10, 2)->nullable();
            $t->timestamps();
            $t->unique(['flock_id', 'recorded_at']);
        });

        Schema::create('ml_predictions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('exploitation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('flock_id')->constrained()->cascadeOnDelete();
            $t->decimal('risk_probability', 5, 4);
            $t->string('risk_level', 10);
            $t->string('model_version', 40);
            $t->string('model_name', 80)->nullable();
            $t->string('data_source', 20)->nullable();   // « synthetic » tant que le modèle n'est pas entraîné sur des données réelles
            $t->unsignedSmallInteger('horizon_days')->default(7);
            $t->date('prediction_date');
            $t->boolean('observed_result')->nullable();  // renseigné après l'horizon : y a-t-il eu un décès ?
            $t->json('features');
            $t->timestamps();
            $t->index(['exploitation_id', 'flock_id', 'prediction_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_predictions');
        Schema::dropIfExists('flock_daily_metrics');
        Schema::table('revenues', fn (Blueprint $t) => $t->string('description', 255)->change());
        Schema::table('expenses', fn (Blueprint $t) => $t->string('description', 255)->change());
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('phone'));
    }
};
