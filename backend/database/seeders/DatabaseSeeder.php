<?php
namespace Database\Seeders;
use App\Models\User;
use App\Models\Exploitation;
use App\Models\ProductionUnit;
use App\Models\Campaign;
use App\Models\Flock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(['email'=>'admin@aviculture-ivato.test'], ['name'=>'Prosper Andriniaina','password'=>Hash::make('ChangeMe123!')]);
        $farm = Exploitation::firstOrCreate(['name'=>"Aviculture d'Ivato"], ['location'=>'Ivato, Madagascar','type'=>'aviculture_mixte','size'=>'small','status'=>'active','manager_name'=>'Prosper Andriniaina']);
        $farm->productionUnits()->firstOrCreate(['code'=>'AVIC-01'], ['name'=>'Poulailler chair','unit_type'=>'chair','capacity'=>200,'status'=>'active']);
        $farm->productionUnits()->firstOrCreate(['code'=>'AVIC-02'], ['name'=>'Poulailler pondeuses','unit_type'=>'ponte','capacity'=>100,'status'=>'active']);
        $chairUnit = ProductionUnit::where('exploitation_id',$farm->id)->where('code','AVIC-01')->firstOrFail();
        $layerUnit = ProductionUnit::where('exploitation_id',$farm->id)->where('code','AVIC-02')->firstOrFail();
        $chairCampaign = Campaign::firstOrCreate(['exploitation_id'=>$farm->id,'name'=>'Cycle chair 2026'], ['production_type'=>'chair','start_date'=>now()->subDays(28)->toDateString(),'planned_end_date'=>now()->addDays(14)->toDateString(),'status'=>'active']);
        $layerCampaign = Campaign::firstOrCreate(['exploitation_id'=>$farm->id,'name'=>'Cycle ponte 2026'], ['production_type'=>'ponte','start_date'=>now()->subMonths(8)->toDateString(),'planned_end_date'=>now()->addMonths(4)->toDateString(),'status'=>'active']);
        Flock::firstOrCreate(['exploitation_id'=>$farm->id,'code'=>'CHA-001'], ['production_unit_id'=>$chairUnit->id,'campaign_id'=>$chairCampaign->id,'name'=>'Poulets de chair · Lot 01','production_type'=>'chair','initial_count'=>200,'current_count'=>186,'entry_date'=>now()->subDays(28)->toDateString(),'status'=>'active']);
        Flock::firstOrCreate(['exploitation_id'=>$farm->id,'code'=>'PON-001'], ['production_unit_id'=>$layerUnit->id,'campaign_id'=>$layerCampaign->id,'name'=>'Poules pondeuses · Lot 01','production_type'=>'ponte','initial_count'=>100,'current_count'=>100,'entry_date'=>now()->subMonths(8)->toDateString(),'status'=>'active']);
        $user->exploitations()->syncWithoutDetaching([$farm->id=>['role'=>'admin']]);
    }
}
