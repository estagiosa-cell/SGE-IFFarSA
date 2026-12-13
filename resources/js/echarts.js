import * as echarts from 'echarts';

window.echarts = echarts;
window.dispatchEvent(new Event('echartsLoaded'));
