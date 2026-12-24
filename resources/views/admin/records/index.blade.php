{{-- Records (payments, passengers, contact persons) for both roles. $scope: 'admin' | 'staff', $table: Livewire component name --}}
@include($scope . '.partials.header')

    @livewire($table, ['scope' => $scope])

@include($scope . '.partials.footer')
