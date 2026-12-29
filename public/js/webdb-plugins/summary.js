window.webdbPlugins = window.webdbPlugins || {};
window.webdbPlugins.summary = {
    label: en => en ? 'Summary' : '集計',
    run({rows,labels,group,metric,en}) {
        const buckets = new Map();
        for (const row of rows) {
            const key = row[group];
            if (!buckets.has(key)) buckets.set(key,[key,0,0,0]);
            const bucket = buckets.get(key);
            bucket[1]++;
            const value = String(row[metric] ?? '').trim();
            if (value && Number.isFinite(Number(value))) {
                bucket[2]++;
                bucket[3]+=Number(value);
            }
        }
        return {
            labels:[labels[group],en?'Rows':'行数',en?'Numbers':'数値件数',(en?'Sum ':'合計 ')+labels[metric],en?'Average':'平均'],
            rows:Array.from(buckets.values(), b=>[...b,b[2]?b[3]/b[2]:null])
        };
    }
};
