<?php
/*
 * Assistant range controls from the Parity Check Tuning Plus Assistant.
 * Copyright 2022-2026, Dave Walker (itimpi).
 * Modified 2026 by alexphillips-dev for Parity Check Tuning Plus.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License version 2, as published by the
 * Free Software Foundation.
 *
 * Limetech is given explicit permission to use this code in any way they like.
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 */
if (!defined('PCT_PLUS_READ_ONLY') || !defined('PCT_PARTIAL_PERCENT_FORMAT')) exit;
?>
// Exact decimal arithmetic preserves individual sectors even near the end of a large array.
var pctCapacityUnits = Object.freeze({MB:1000000,GB:1000000000,TB:1000000000000,
    MiB:1048576,GiB:1073741824,TiB:1099511627776});
function pctCapacityText(sector, unit) {
    if (sector === '') return '';
    const bytes = BigInt(sector)*512n, scale = BigInt(pctCapacityUnits[unit]);
    let fraction = '', remainder = bytes%scale;
    while (remainder) {
        remainder *= 10n;
        fraction += String(remainder/scale);
        remainder %= scale;
    }
    return String(bytes/scale)+(fraction ? '.'+fraction : '');
}

function pctCapacityEdge(text, unit, end) {
    if (text.length>50 || !/^(?:\d+(?:\.\d{0,32})?|\.\d{1,32})$/.test(text)) return null;
    const [integer,fraction=''] = text.split('.');
    const scaled = BigInt((integer || '0')+fraction.padEnd(32,'0'));
    const bytes = scaled*BigInt(pctCapacityUnits[unit]), divisor = 512n*10n**32n;
    if (bytes>BigInt(totalSectors)*divisor) return null;
    return {scaled,sector:String((bytes+(end ? divisor-1n : 0n))/divisor)};
}

function pctPercentEdge(text, end) {
    // Match pctPercentSector for all 39 possible fractional digits.
    const [integer,fraction=''] = text.split('.');
    const scaled = BigInt((integer || '0')+fraction.padEnd(39,'0'));
    const divisor = 10n**41n;
    if (scaled > divisor) return null;
    return {scaled,sector:String((scaled*BigInt(totalSectors)+(end ? divisor-1n : 0n))/divisor)};
}

function setProblemType(form) {
    const unitName = form.parityProblemPlusType.value;
    for (const edge of ['Start','End']) {
        const row = form.querySelector('#parityProblemPlusCapacity'+edge);
        row.hidden = !Object.prototype.hasOwnProperty.call(pctCapacityUnits,unitName);
        row.querySelector('bdi').textContent = unitName;
    }
    for (const unit of ['Sector','Percent']) {
        const selected = form.parityProblemPlusType.value === unit.toLowerCase();
        for (const edge of ['Start','End']) {
            form.querySelector('#parityProblemPlus' + unit + edge).style.display = selected ? 'inline' : 'none';
        }
    }
    return checkStartEnd(form);
}

function pctRangePercent(sector) {
    // Integer division keeps adjacent sectors distinct even just below 100%.
    // At the largest safe array size one sector is still over 10^-14 percent.
    const size = BigInt(totalSectors);
    const scale = BigInt(10) ** BigInt(16);
    const scaled = (BigInt(sector) * BigInt(100) * scale + size / BigInt(2)) / size;
    const fraction = String(scaled % scale).padStart(16,'0').replace(/0+$/, '');
    return String(scaled / scale) + (fraction ? '.' + fraction : '');
}

function pctRangeDraft(form) {
    if (!pctProblemReady || pctProblemActive || noParity) return {};
    if (!Number.isSafeInteger(totalSectors) || totalSectors <= 0)
        return {error:<?=pctJ('Array size is not available')?>};
    const type = form.parityProblemPlusType.value;
    const capacity = Object.prototype.hasOwnProperty.call(pctCapacityUnits,type);
    if (!capacity && !['sector','percent'].includes(type))
        return {error:<?=pctJ('Choose sectors or percentages')?>, invalid:[form.parityProblemPlusType]};
    const percent = type === 'percent';
    const inputs = capacity ? [form.querySelector('#pa-StartCapacity'),form.querySelector('#pa-EndCapacity')]
                           : percent ? [form.parityProblemPlusStartPercent, form.parityProblemPlusEndPercent]
                           : [form.parityProblemPlusStartSector, form.parityProblemPlusEndSector];
    const other = percent ? [form.parityProblemPlusStartSector, form.parityProblemPlusEndSector]
                          : [form.parityProblemPlusStartPercent, form.parityProblemPlusEndPercent];
    const pattern = percent ? <?=json_encode(PCT_PARTIAL_PERCENT_FORMAT)?> : <?=json_encode(PCT_PARTIAL_SECTOR_FORMAT)?>;
    const format = new RegExp('^' + pattern + '$(?![\\s\\S])');
    const previous = form.pctRangeState;
    if (capacity && previous?.unit !== type) {
        inputs.forEach((input,i) => {
            const sector = previous ? previous.edges[i].sector :
                (i ? form.parityProblemPlusEndSector : form.parityProblemPlusStartSector).value;
            input.value = previous?.edges[i][type] ?? (/^\d+$/.test(sector) ? pctCapacityText(sector,type) : '');
        });
    }
    const positions = capacity ? inputs.map((input,i)=>pctCapacityEdge(input.value,type,i)) : null;
    const edges = inputs.map((input,i) => {
        const text = input.value;
        // Unit switches display the other representation of the same endpoint.
        // Recompute only edited endpoints, including edits made before blur.
        const prior = previous && previous.size === totalSectors && previous.edges[i];
        if (prior && prior[type] === text) return prior;
        if (capacity) {
            const value = positions[i];
            if (!value) return {source:'sector', sector:'',percent:'',[type]:text,invalid:true};
            if (prior && value.sector === prior.sector) return {...prior,[type]:text};
            return {source:'sector',sector:value.sector,percent:pctRangePercent(value.sector),[type]:text};
        }
        const value = format.test(text) && (percent ? pctPercentEdge(text,i) : Number(text) <= totalSectors);
        if (!value)
            return {source:type,sector:'',percent:'',[type]:text,invalid:true};
        if (!percent) return {source:type,sector:text,percent:pctRangePercent(text)};
        return {source:type,sector:value.sector,percent:text};
    });
    const [first,last] = edges;
    const mixed = first.source !== last.source;
    const untouched = previous && edges.every((edge,i) => previous.edges[i] === edge);
    const source = untouched ? previous.source : (mixed ? (capacity ? 'sector' : type) : first.source);
    // Unit switches may round a reversed pair of sub-sector endpoints into
    // increasing sectors. Only a user edit can repair an invalid ordering.
    const stillReversed = previous?.reversed && previous.size === totalSectors && (untouched || previous.unit !== type);
    form.pctRangeState = {size:totalSectors,edges,source,unit:type,reversed:stillReversed};
    if (capacity) {
        form.parityProblemPlusStartSector.value = first.sector;
        form.parityProblemPlusEndSector.value = last.sector;
    }
    other.forEach((input,i) => {input.value = edges[i][percent ? 'sector' : 'percent'];});
    const invalid = inputs.filter((input,i) => edges[i].invalid);
    if (capacity && invalid.length) return {invalid,error:<?=pctJ('Enter a decimal capacity within the array using a decimal point.')?>};
    if (invalid.length) return {invalid,error:percent
        ? <?=pctJ('Percentage endpoints must be between 0 and 100')?>
        : <?=pctJ('Sector endpoints must be whole numbers within the disk')?>};

    const start = Number(first.sector), end = Number(last.sector);
    const percentages = source === 'percent' ? edges.map((edge,i)=>pctPercentEdge(edge.percent,i)) : null;
    if (stillReversed || end <= start || (capacity && positions[1].scaled <= positions[0].scaled)
        || (percentages && percentages[1].scaled <= percentages[0].scaled)) {
        form.pctRangeState.reversed = true;
        return {error:<?=pctJ('The end point must be larger than the start')?>, invalid:[inputs[1]]};
    }
    // A mixed pair can only be submitted in percentages if the server's
    // floor/ceil operations reproduce the untouched sector exactly.
    if (mixed && percentages && percentages.some((edge,i)=>edge.sector !== edges[i].sector))
        form.pctRangeState.source = 'sector';
    const correction = form.parityProblemPlusCorrect.value;
    if (!['0','1'].includes(correction))
        return {error:<?=pctJ('Choose whether to write corrections')?>, invalid:[form.parityProblemPlusCorrect]};
    return {
        values:{start,end,aligned:start - start % <?=PCT_PARTIAL_SECTOR_ALIGNMENT?>,correct:correction === '1'},
        request:{parityProblemPlusType:form.pctRangeState.source, parityProblemPlusCorrect:correction,
            parityProblemPlusStartSector:first.sector, parityProblemPlusEndSector:last.sector,
            parityProblemPlusStartPercent:first.percent, parityProblemPlusEndPercent:last.percent}
    };
}

function pctRangeValues(form) {
    return pctRangeDraft(form).values || null;
}

function pctRangeRequest(form) {
    return pctRangeDraft(form).request || null;
}

function checkStartEnd(form, showError = false) {
    const {values, error='', invalid=[]} = pctRangeDraft(form);
    form.elements['#apply'].disabled = !values;
    const message = form.querySelector('.pct-range-error');
    message.textContent = error;
    message.hidden = !error;
    for (const input of form.querySelectorAll('[name^="parityProblemPlus"],[data-capacity]')) {
        input.setAttribute('aria-invalid',String(invalid.includes(input)));
    }
    const preview = form.querySelector('.pct-range-preview');
    if (values) {
        const mode = values.correct ? <?=pctJ('Correcting')?> : <?=pctJ('Non-Correcting')?>;
        preview.textContent = <?=pctJ('Aligned start sector')?> + ': ' + values.aligned + ' · '
            + <?=pctJ('Requested end sector')?> + ': ' + values.end + ' · ' + mode;
    } else {
        preview.textContent = '';
        if (showError && invalid.length) invalid[0].focus();
    }
    if (form.pctPreview) form.pctPreview(values);
    return Boolean(values);
}

function changeProblemStartSector(form) {return checkStartEnd(form);}
function changeProblemStartPercent(form) {return checkStartEnd(form);}
function changeProblemEndSector(form) {return checkStartEnd(form);}
function changeProblemEndPercent(form) {return checkStartEnd(form);}
