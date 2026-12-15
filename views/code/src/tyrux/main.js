import { Tyrux } from "./lib/tyrux.js";
import { headerHandler, errorHandler, CtrLoading, Ctr_Default_Loading_Config } from "../../tyrax/config.js";
import Ctr from "../mods/ctr.js";

const baseURL = "";   //Backend url end-point
const baseRoute = "";   // Default api rout
const backend = "/api/";  // This app default backend path

const headers = headerHandler;

const config = {
    error: (err, message) => { // Tyrax error handler ::CodeTazer
        errorHandler(err, message);
    },

    baseURL: backend
};

const api = new Tyrux();
const tyreq = new Tyrux(config);

function tyrux(request) {
    // Use for default setup..:: CodeYRO
    const head = request.headers ?? null;

    if (head) {
        request.headers = { ...head, ...headers};

        const ctype = head["Content-Type"]?.toLowerCase();

        if (ctype === "pict" ||
            ctype === "image" ||
            ctype === "file" ||
            ctype === "multipart/form-data") {
            delete request.headers["Content-Type"];
        }
    } else {
        request.headers = { ...headers };
    }

    tyreq.request(request);
}

//Exports here...
window.tyrux = tyrux;
window.TYRUX = Tyrux;
window.baseURL = baseURL;
window.baseRoute = baseRoute;
window.tyreq = tyreq;
window.backend = backend;

/**
 * tyruxRequest is a raw request
 * above setup doesn't apply here, but you can use them and attach to tyruxRequest
 */

const tyrequest = { // For raw/universal request :: CodeYRO
    config: {},
    api(option) {
        api.request(configure._mergeOptions(option, this));
    },
    post(option) {
        option.method = "POST";
        api.request(configure._mergeOptions(option), this);
    },
    put(option) {
        option.method = "PUT";
        api.request(configure._mergeOptions(option), this);
    },
    get(option) {
        option.method = "GET";
        api.request(configure._mergeOptions(option), this);
    },
    patch(option) {
        option.method = "PATCH";
        api.request(configure._mergeOptions(option), this);
    },
    delete(option) {
        option.method = "DELETE";
        api.request(configure._mergeOptions(option), this);
    },
    head(option) {
        option.method = "HEAD";
        api.request(configure._mergeOptions(option), this);
    },
    options(option) {
        option.method = "OPTIONS";
        api.request(configure._mergeOptions(option), this);
    },
    async(option) {
        return new Promise((resolve, reject) => {
            api.request(configure._mergeOptions({
                ...option,
                response: res => resolve(res),
                error: err => reject(err)
            }, this));
        });
    }
};

const configure = {
    _mergeOptions(option, tyrax) {
        const global = tyrax.config || {};
        if (option?.loading) {
            let fc1 = undefined;
            let fc2 = undefined;
            if (typeof option?.loading == "string") {
                fc1 = () => Ctr.set_loading(true, option?.loading);
                fc2 = () => Ctr.set_loading(false, option?.loading);
            } else if (typeof option?.loading == "object") {
                let ld = option?.loading;
                fc1 = () => Ctr.set_loading(true, ld.id ?? ld.element, ld.size, {color:ld.color ?? Ctr_Default_Loading_Config.color ?? undefined});
                fc2 = () => Ctr.set_loading(false, ld.id ?? ld.element, ld.size, {color:ld.color ?? Ctr_Default_Loading_Config.color ?? undefined});
            } else {
                fc1 = () => CtrLoading.wait();
                fc2 = () => CtrLoading.done();
            }

            if (!option?.wait) {
                option.wait = () => fc1();
            }
            if (!option?.done) {
                option.done = () => fc2();
            }
        }
        const merged = {
            ...global,
            ...option,
            headers: {
                ...(global.headers || {}),
                ...(option.headers || {})
            },
            response: (res) => {
                if (typeof global?.response === "function") global.response(res);
                if (typeof global?.Response === "function") global.Response(res);
                if (typeof option?.response === "function") option.response(res);
                if (typeof option?.Response === "function") option.Response(res);
            }
        };

        if (typeof global?.wait === "function" || typeof option?.wait === "function") {
            merged.wait = (xhr) => {
                if (typeof global?.wait === "function") global.wait(xhr);
                if (typeof option?.wait === "function") option.wait(xhr);
            };
        }

        if (typeof global?.done === "function" || typeof option?.done === "function") {
            merged.done = (xhr) => {
                if (typeof global?.done === "function") global.done(xhr);
                if (typeof option?.done === "function") option.done(xhr);
            };
        }

        if (typeof global?.error === "function" || typeof option?.error === "function") {
            merged.error = (err) => {
                if (!option.error) {
                    errorHandler(err, err.message ?? "Error Occur, please check console.");
                } else {
                    if (typeof global?.error === "function") global.error(err);
                    if (typeof option?.error === "function") option.error(err);
                }
            };
        }
        return merged;
    }
};

const opt = {
    url: undefined,
    request: undefined,
    response: undefined,
    wait: undefined,
    done: undefined,
    headers: undefined,
    error: undefined,
    catch: undefined,
    test: undefined,
    inspect: undefined,
    csrf: true,
    route: undefined,
    page: undefined,
    res: undefined,
    loading: false,
    dataOnly: false,
    action: undefined,
    table: undefined,
    where: undefined,
    query: undefined,
    req: undefined,
    params: undefined
};

const tyrax = { // tyrux default config :: CodeTazeR
    config: {},

    _request(option, method) {
        option.method = method;
        return new Promise((resolve, reject) => {
            tyrux(configure._mergeOptions({
                ...option,
                response: (res) => { option.response?.(res); resolve(res); }
            }, this));
        });
    },

    api(options)       { return this._request(options, options.method || "GET"); },
    post(options = opt) { return this._request(options, "POST"); },
    put(options = opt)  { return this._request(options, "PUT"); },
    get(options = opt)  { return this._request(options, "GET"); },
    async get_result(url, where, others = null) {
        let options = opt;
        options.url = url;
        if(typeof where == "object"){
            options.where = where;
        }else{
            options.where = {"q":where};
        }
        if(others){
            options = {...options, ...others};
        }

        let result = await this._request(options, "GET");
        return result ?? [];
    },
    async get_data(url, where, others = null){
        let res = await this.get_result(url, where, others);
        return res.data ?? [];
    },
    patch(options = opt){ return this._request(options, "PATCH"); },
    delete(options = opt){ return this._request(options, "DELETE"); },
    head(options = opt) { return this._request(options, "HEAD"); },
    options(options = opt){ return this._request(options, "OPTIONS"); },

    async(option = opt, autoResolve = false) {
        return new Promise((resolve, reject) => {
            if(autoResolve){
                option.error = (err)=>{if(option.dataOnly){console.error(err);resolve([]);}else{reject(err);}};
            }
            tyrux({
                ...option,
                response: res => {if(option.dataOnly){resolve(res.data ?? []);}else{resolve(res);}},
            });
        });
    },
     paginate_offset(page = 1, limit = 10) {
        page = Math.max(1, parseInt(page) || 1);
        limit = Math.max(1, parseInt(limit) || 1);
    
        return (page - 1) * limit;
    },
     db_paginate(page = 1, limit = 10) {
        page = Math.max(1, parseInt(page) || 1);
        limit = Math.max(1, parseInt(limit) || 1);
    
        return {
            limit: limit,
            offset: this.paginate_offset(page, limit)
        };
    },
    ctrql(option = { ...opt, method: "POST", param: undefined, encodeImages: undefined, extra: undefined, accept: undefined, columns: undefined, update: undefined, query: undefined, validation: undefined, validationType: "default", unique: undefined, function: undefined, realtime: undefined }) {
        option.url = "ctrx_x_ctrql_request_authorized_ql";
        let par = option?.param ?? option?.where ?? option.request ?? option.data ?? undefined;
        let newpar = new Object();
        if (par instanceof FormData) {
            par.forEach((value, key) => {
                newpar[key] = value;
            });
        } else {
            newpar = par;
        }
        option.request = {
            action: option?.action ?? null,
            param: newpar,
            update: option?.update ?? null,
            columns: option.columns ?? option?.accept ?? null,
            extra: option?.extra ?? null,
            table: option?.table ?? null,
            encodeImages: option?.encodeImages ?? null,
            query: option?.query ?? option.sql ?? null,
            validation: option?.validation ?? null,
            validationType: option?.validationType ?? null,
            unique: option?.unique ?? null,
            function: option.function ?? null,
            realtime: option?.realtime
        };
        delete option.data;
        option.method = "POST";
        if (option.loading == undefined) {
            option.loading = false;
        }
        tyrux(configure._mergeOptions(option, this));
    },

    async ctrsync(options = { ...opt, dataOnly: false, errorType: "console" }) {
        let result = await new Promise((resolve, reject) => {
            let errs = options.error ? { error: (err) => reject(err) } : { error: (err) => errorHandler(err, err.message ?? "There is an error, please check your console.") };
            this.ctrql({
                ...options,
                response: (send) => resolve(send),
                ...errs
            });
        });

        if (options.response && typeof options.response == "function") {
            if (options.dataOnly) {
                if (result.code) {
                    if (result.code == 200) {
                        options.response(result.data ?? [], result);
                    } else {
                        console.error(result.message ?? "CTRQL Server error", result);
                        options.response([], result);
                    }
                }
            } else {
                options.response(result);
            }
            return;
        }

        if (options.dataOnly) {
            if (result.code) {
                if (result.code == 200) {
                    return result?.data ?? [];
                } else {
                    if (options.errorType == "console") {
                        console.error(result.message ?? "CTRQL Server error", result);
                        return [];
                    } else {
                        alert(result.message ?? "CTRQL Server error");
                        console.error(result.message ?? "CTRQL Server error", result);
                        return [];
                    }
                }
            } else {
                console.error(result);
                return [];
            }
        }
        return result;
    },

    async insert(options = { ...opt, data: undefined }) {
        return await this.ctrsync({
            table: options.table,
            action: "insert",
            data: options.data,
            response: options.response,
            res: options.res,
            loading: options.loading
        });
    },
    async update(options = { ...opt, update: undefined }) {
        return await this.ctrsync({
            table: options.table,
            action: "update",
            update: options.update,
            where: options.where,
            response: options.response,
            res: options.res,
            loading: options.loading
        });
    },
    async remove(options = { ...opt }) {
        return await this.ctrsync({
            table: options.table,
            action: "delete",
            where: options.where,
            response: options.response,
            res: options.res,
            loading: options.loading
        });
    },
    async findOne(options = { ...opt }) {
        return await this.ctrsync({
            action: "findOne",
            table: options.table,
            where: options.where ?? {},
            dataOnly: options.dataOnly,
            response: options.response,
            res: options.res,
            loading: options.loading
        });
    },
    async select(options = { ...opt }) {
        return await this.ctrsync({
            action: "select",
            table: options.table,
            where: options.where ?? {},
            dataOnly: options.dataOnly,
            response: options.response,
            res: options.res,
            loading: options.loading
        });
    },
    async query(options = { ...opt }) {
        return await this.ctrsync({
            action: "query",
            query: options.query,
            dataOnly: options.dataOnly,
            response: options.response,
            res: options.res,
            loading: options.loading
        });
    },
    async userData() {
        let data = await this.ctrsync({
            action: "userdata",
            dataOnly: true
        });

        return data;
    },
    async setUserData(data) {
        return await this.ctrsync({
            action: "setUserData",
            data: data ?? {}
        });
    },
    async deleteUserData(options = { ...opt }) {
        return await this.ctrsync({
            action: "removeUserData",
            data: options.data ?? {},
            response: options.response,
            res: options.res,
            loading: options.loading
        });
    }
};

function CtrObjectToFormData(obj) {
    const formData = new FormData();
    for (const [key, value] of Object.entries(obj)) {
        if (value instanceof FormData) {
            for (const [k, v] of value.entries()) {
                formData.append(`${key}[${k}]`, v);
            }
        }

        else if (Array.isArray(value)) {
            value.forEach(v => formData.append(`${key}[]`, v));
        }
        else if (typeof value === "object" && value !== null) {
            Object.entries(value).forEach(([k, v]) => {
                formData.append(`${key}[${k}]`, v);
            });
        }

        else {
            formData.append(key, value);
        }
    }

    return formData;
}

const tyrsync = { // For async/await tyrax :: CodeTazeR
    config: {},
    api(option = opt) {
        return tyrax.async(configure._mergeOptions(option));
    },
    post(option = opt) {
        return tyrax.async(configure._mergeOptions({ ...option, method: "POST" }, this));
    },
    put(option = opt) {
        return tyrax.async(configure._mergeOptions({ ...option, method: "PUT" }, this));
    },
    get(option = opt) {
        return tyrax.async(configure._mergeOptions({ ...option, method: "GET" }, this));
    },
    patch(option = opt) {
        return tyrax.async(configure._mergeOptions({ ...option, method: "PATCH" }, this));
    },
    delete(option = opt) {
        return tyrax.async(configure._mergeOptions({ ...option, method: "DELETE" }, this));
    },
    head(option = opt) {
        return tyrax.async(configure._mergeOptions({ ...option, method: "HEAD" }, this));
    }
};

function get_form_data(selector) {
    let form = null;
    if (selector.charAt(0) === "#" || selector.charAt(0) === ".") {
        form = document.querySelector(selector);
    } else {
        form = document.querySelector(`#${selector}`);
    }
    if (!form) return null;
    const formData = new FormData(form);
    const dataObject = {};
    formData.forEach((value, key) => {
        dataObject[key] = value;
    });
    return dataObject;
}

if (typeof window !== "undefined") {
    window.get_form_data = get_form_data;
}

if (typeof module !== "undefined" && typeof module.exports !== "undefined") {
    module.exports = SECURE;
}

const Tyrax = tyrax;
const Tyrsync = tyrsync;
export {
    tyrax,
    tyrequest,
    tyrsync,
    tyrux,
    Tyrsync
};
export default Tyrax;