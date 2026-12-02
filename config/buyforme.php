<?php

return [

    // Share of the estimated total (budget + delivery fee) a GCash customer sends before the rider buys,
    // rounded UP to a whole peso. 100 = the whole budget is prepaid, and the rider returns any change.
    'advance_percent' => 100,

    // The rider may record an actual cost at most this much above the customer's budget.
    // Beyond it, the rider contacts the customer and an administrator adjusts the amount.
    'overrun_percent' => 10,

    // Most open (not delivered / cancelled) requests one customer may have at once.
    'max_open_requests' => 3,

    // The budget a customer may enter, in pesos.
    'min_budget' => 20,
    'max_budget' => 5000,

    // Cash on Delivery: the rider fronts the money, so the budget is capped lower.
    'max_cod_budget' => 1000,

    // Sanity ceiling used when an administrator sets the actual cost, in pesos.
    'max_estimate' => 100000,

];